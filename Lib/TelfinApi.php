<?php
/*
 * MikoPBX - free phone system for small business
 * Copyright © 2017-2026 Alexey Portnov and Nikolay Beketov
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with this program.
 * If not, see <https://www.gnu.org/licenses/>.
 */

namespace Modules\ModuleTelfinPbx\Lib;

use DateTimeInterface;
use DateTimeZone;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * HTTP-клиент REST API Телфин (https://{host}/api/ver1.0/).
 *
 * Авторизация — OAuth2 client_credentials доверенного (trusted) приложения: App ID + App Secret →
 * POST /oauth/token → Bearer-токен (обычно на 3600 с, refresh_token у trusted-приложений нет).
 * Токен и client_id кэшируются в файле (права 0600), чтобы не тратить лимит запросов
 * (на /call_history/ — 400 запросов в час на клиента, ответ 429 rate_limit_exceeded).
 */
class TelfinApi
{
    public const DEFAULT_HOST = 'apiproxy.telphin.ru';
    public const CALL_HISTORY_PAGE_SIZE = 500;

    private const API_PREFIX = '/api/ver1.0';
    private const TOKEN_SAFETY_MARGIN_SEC = 120;
    private const CACHE_DIR = '/var/tmp/ModuleTelfinPbx';

    private string $host;
    private string $appId;
    private string $appSecret;
    private ?Logger $logger;
    private Client $client;

    /** HTTP-код последнего запроса (0 — сетевая ошибка). */
    public int $lastCode = 0;
    /** Текст последней ошибки (пусто — ошибок нет). */
    public string $lastError = '';

    public function __construct(string $host, string $appId, string $appSecret, ?Logger $logger = null)
    {
        $this->host = self::normalizeHost($host);
        $this->appId = trim($appId);
        $this->appSecret = trim($appSecret);
        $this->logger = $logger;
        $this->client = new Client([
            'timeout' => 60,
            'connect_timeout' => 10,
            'http_errors' => false,
            // Требование API: обязательно сжатие ответа.
            'decode_content' => 'gzip',
            'headers' => ['Accept-Encoding' => 'gzip', 'Accept' => 'application/json'],
        ]);
    }

    /**
     * Приводит адрес API к хосту: «https://apiproxy.telphin.ru/» → «apiproxy.telphin.ru».
     */
    public static function normalizeHost(string $host): string
    {
        $host = trim($host);
        $host = preg_replace('~^https?://~i', '', $host);
        $host = rtrim((string)$host, '/');
        return $host !== '' ? $host : self::DEFAULT_HOST;
    }

    /**
     * Формат даты запросов Телфин: «YYYY-MM-DD HH:MM:SS» в UTC (интервал фильтруется по init_time_gmt).
     */
    public static function formatDate(DateTimeInterface $date): string
    {
        $utc = (new \DateTimeImmutable('@' . $date->getTimestamp()))->setTimezone(new DateTimeZone('UTC'));
        return $utc->format('Y-m-d H:i:s');
    }

    /**
     * Путь файла кэша токена: зависит от хоста и учётных данных, поэтому смена ключей в UI
     * автоматически инвалидирует кэш.
     */
    private function cacheFile(): string
    {
        return self::CACHE_DIR . '/token-' . md5($this->host . '|' . $this->appId . '|' . $this->appSecret) . '.json';
    }

    private function readCache(): array
    {
        $file = $this->cacheFile();
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string)@file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    private function writeCache(array $data): void
    {
        if (!is_dir(self::CACHE_DIR)) {
            @mkdir(self::CACHE_DIR, 0700, true);
        }
        $file = $this->cacheFile();
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode($data)) !== false) {
            @chmod($tmp, 0600);
            @rename($tmp, $file);
        }
    }

    /**
     * Возвращает действующий access token (из кэша или новый).
     */
    public function getToken(bool $force = false): string
    {
        $cache = $this->readCache();
        if (!$force && !empty($cache['access_token']) && (int)($cache['expires_at'] ?? 0) > time()) {
            return (string)$cache['access_token'];
        }
        if ($this->appId === '' || $this->appSecret === '') {
            $this->lastError = 'App ID / App Secret are not set';
            return '';
        }
        try {
            $response = $this->client->post('https://' . $this->host . '/oauth/token', [
                'form_params' => [
                    'grant_type' => 'client_credentials',
                    'client_id' => $this->appId,
                    'client_secret' => $this->appSecret,
                ],
            ]);
        } catch (GuzzleException $e) {
            $this->lastCode = 0;
            $this->lastError = 'oauth: ' . $e->getMessage();
            $this->log('Token request failed', ['error' => $e->getMessage()]);
            return '';
        }
        $this->lastCode = $response->getStatusCode();
        $data = json_decode((string)$response->getBody(), true);
        if ($this->lastCode !== 200 || empty($data['access_token'])) {
            $this->lastError = 'oauth: HTTP ' . $this->lastCode . ' ' . self::errorText($data);
            $this->log('Token request rejected', ['code' => $this->lastCode, 'error' => self::errorText($data)]);
            return '';
        }
        $ttl = max(60, (int)($data['expires_in'] ?? 3600) - self::TOKEN_SAFETY_MARGIN_SEC);
        $cache['access_token'] = (string)$data['access_token'];
        $cache['expires_at'] = time() + $ttl;
        $this->writeCache($cache);
        return $cache['access_token'];
    }

    /**
     * GET-запрос к API с Bearer-токеном. При 401 токен перевыпускается и запрос повторяется один раз.
     *
     * @return mixed|null декодированный JSON или null при ошибке
     */
    public function get(string $path, array $query = [])
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $token = $this->getToken($attempt > 0);
            if ($token === '') {
                return null;
            }
            try {
                $response = $this->client->get('https://' . $this->host . self::API_PREFIX . $path, [
                    'headers' => ['Authorization' => 'Bearer ' . $token],
                    'query' => self::buildQuery($query),
                ]);
            } catch (GuzzleException $e) {
                $this->lastCode = 0;
                $this->lastError = $path . ': ' . $e->getMessage();
                $this->log('Request failed', ['path' => $path, 'error' => $e->getMessage()]);
                return null;
            }
            $this->lastCode = $response->getStatusCode();
            if ($this->lastCode === 401 && $attempt === 0) {
                continue;
            }
            $data = json_decode((string)$response->getBody(), true);
            if ($this->lastCode !== 200) {
                $this->lastError = $path . ': HTTP ' . $this->lastCode . ' ' . self::errorText($data);
                $this->log('Request rejected', [
                    'path' => $path,
                    'code' => $this->lastCode,
                    'error' => self::errorText($data),
                    'ratelimit_reset' => $response->getHeaderLine('X-RateLimit-Reset'),
                ]);
                return null;
            }
            $this->lastError = '';
            return $data;
        }
        return null;
    }

    /**
     * Массивы параметров Телфин передаёт повтором ключа (extension_id=1&extension_id=2),
     * а не PHP-нотацией extension_id[0]=1.
     */
    private static function buildQuery(array $query): string
    {
        $parts = [];
        foreach ($query as $key => $value) {
            foreach ((array)$value as $item) {
                $parts[] = rawurlencode((string)$key) . '=' . rawurlencode((string)$item);
            }
        }
        return implode('&', $parts);
    }

    /**
     * client_id учётной записи, от имени которой работает приложение (GET /user/), с кэшем.
     */
    public function getClientId(): string
    {
        $cache = $this->readCache();
        if (!empty($cache['client_id'])) {
            return (string)$cache['client_id'];
        }
        $user = $this->get('/user/');
        if (!is_array($user) || empty($user['client_id'])) {
            if ($this->lastError === '') {
                $this->lastError = '/user/: client_id is empty';
            }
            return '';
        }
        $cache = $this->readCache();
        $cache['client_id'] = (string)$user['client_id'];
        $this->writeCache($cache);
        return $cache['client_id'];
    }

    /**
     * Страница истории вызовов (по init_time_gmt, по возрастанию).
     *
     * @return array|null список call_history или null при ошибке
     */
    public function getCallHistoryPage(string $clientId, string $dateFrom, string $dateTo, int $page, int $perPage = self::CALL_HISTORY_PAGE_SIZE): ?array
    {
        $data = $this->get('/client/' . rawurlencode($clientId) . '/call_history/', [
            'start_datetime' => $dateFrom,
            'end_datetime' => $dateTo,
            'order' => 'asc',
            'page' => $page,
            'per_page' => $perPage,
        ]);
        if (!is_array($data)) {
            return null;
        }
        $rows = $data['call_history'] ?? [];
        return is_array($rows) ? $rows : [];
    }

    /**
     * Ищет начало истории звонков клиента (для загрузки «без ограничения» глубины).
     *
     * API не принимает интервал длиннее двух месяцев, поэтому идём назад окнами по
     * $windowDays дней, по одному запросу per_page=1 на окно. Останавливаемся после
     * $maxEmptyWindows пустых окон подряд или на $maxWindows окнах (≈5 лет).
     *
     * @return \DateTimeImmutable|null начало самого раннего непустого окна; null — истории нет или ошибка
     */
    public function findHistoryStart(string $clientId, \DateTimeImmutable $now, int $windowDays = 59, int $maxEmptyWindows = 3, int $maxWindows = 31): ?\DateTimeImmutable
    {
        $earliest = null;
        $empty = 0;
        $windowEnd = $now;
        for ($i = 0; $i < $maxWindows && $empty < $maxEmptyWindows; $i++) {
            $windowStart = $windowEnd->modify('-' . $windowDays . ' days');
            $rows = $this->getCallHistoryPage($clientId, self::formatDate($windowStart), self::formatDate($windowEnd), 1, 1);
            if ($rows === null) {
                break;
            }
            if (empty($rows)) {
                $empty++;
            } else {
                $empty = 0;
                $earliest = $windowStart;
            }
            $windowEnd = $windowStart;
        }
        return $earliest;
    }

    /**
     * Список внутренних номеров клиента (для имён сотрудников в CDR).
     *
     * @return array|null
     */
    public function getExtensions(string $clientId): ?array
    {
        $data = $this->get('/client/' . rawurlencode($clientId) . '/extension/', ['per_page' => 1000]);
        return is_array($data) ? $data : null;
    }

    /**
     * Постоянная ссылка на файл записи во внешнем хранилище (если в call_history её не было).
     */
    public function getRecordStorageUrl(string $clientId, string $recordUuid): string
    {
        $data = $this->get('/client/' . rawurlencode($clientId) . '/record/' . rawurlencode($recordUuid) . '/storage_url/');
        return is_array($data) ? (string)($data['record_url'] ?? '') : '';
    }

    /**
     * Скачивает файл записи по ссылке хранилища (storage.telphin.ru, без авторизации) в $path.
     *
     * @return bool true — файл скачан и непуст
     */
    public function downloadToFile(string $url, string $path): bool
    {
        try {
            $response = $this->client->get($url, ['sink' => $path, 'timeout' => 120]);
        } catch (GuzzleException $e) {
            @unlink($path);
            $this->lastCode = 0;
            $this->lastError = 'download: ' . $e->getMessage();
            return false;
        }
        $this->lastCode = $response->getStatusCode();
        clearstatcache(true, $path);
        if ($this->lastCode !== 200 || !is_file($path) || filesize($path) === 0) {
            @unlink($path);
            $this->lastError = 'download: HTTP ' . $this->lastCode;
            return false;
        }
        return true;
    }

    /**
     * Краткий текст ошибки из JSON-ответа Телфин ({"status": "...", "message": "..."}).
     */
    private static function errorText($data): string
    {
        if (!is_array($data)) {
            return '';
        }
        $parts = [];
        foreach (['status', 'error', 'message', 'error_description'] as $key) {
            if (!empty($data[$key]) && is_scalar($data[$key])) {
                $parts[] = (string)$data[$key];
            }
        }
        return implode(' ', $parts);
    }

    private function log(string $header, array $data): void
    {
        if ($this->logger !== null) {
            $this->logger->writeError($data, $header);
        }
    }
}
