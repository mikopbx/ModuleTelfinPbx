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

/**
 * Импорт истории звонков и записей разговоров из Облачной АТС Телфин.
 *
 *   php synchCdr.php                    — основной проход (cron ежеминутно): окно [offset − overlap, now − lag],
 *                                         двигает offset; в конце — дозагрузка отложенных записей;
 *   php synchCdr.php -- --lookback=720  — дозагрузка за последние N минут (cron раз в 30 минут): ловит длинные
 *                                         звонки, попавшие в историю после ухода окна; offset не трогает.
 */

use MikoPBX\Core\System\BeanstalkClient;
use MikoPBX\Core\System\Storage;
use MikoPBX\Core\System\Util;
use MikoPBX\Core\Workers\WorkerCallEvents;
use Modules\ModuleTelfinPbx\Lib\Logger;
use Modules\ModuleTelfinPbx\Lib\TelfinApi;
use Modules\ModuleTelfinPbx\Lib\TelfinCdrHelper;
use Modules\ModuleTelfinPbx\Models\CallHistory;
use Modules\ModuleTelfinPbx\Models\ModuleTelfinPbx;

require_once 'Globals.php';

// Лаг от текущего момента: звонок попадает в историю только после завершения.
const TELFIN_SYNC_LAG_MINUTES = 1;
// Перекрытие с предыдущим окном (звонки, проиндексированные Телфин с задержкой).
const TELFIN_SYNC_OVERLAP_MINUTES = 30;
// Максимальный размер одного окна запроса (объём внутри окна разбивается на страницы; API
// допускает интервал не длиннее двух месяцев).
const TELFIN_MAX_WINDOW_HOURS = 24 * 7;
// Бюджет страниц call_history на один запуск (лимит API — 400 запросов/час на /call_history/).
const TELFIN_MAX_PAGES_PER_RUN = 40;
// Бюджет скачиваний записей на один запуск (остальные останутся pending до следующего запуска).
const TELFIN_MAX_DOWNLOADS_PER_RUN = 300;
// Дозагрузка отложенных записей: число попыток (глубина — с начала текущего месяца).
const TELFIN_RETRY_MAX_ATTEMPTS = 10;
// Кэш справочника добавочных (имена сотрудников).
const TELFIN_EXTENSIONS_TTL_SEC = 3600;
const TELFIN_CACHE_DIR = '/var/tmp/ModuleTelfinPbx';
defined('TELFIN_LOCK_FILE') || define('TELFIN_LOCK_FILE', '/var/run/telfin-sync.lock');

$lookbackMinutes = 0;
foreach ($argv as $arg) {
    if (preg_match('/^--lookback=(\d+)$/', (string)$arg, $m)) {
        $lookbackMinutes = (int)$m[1];
    }
}
$isLookback = $lookbackMinutes > 0;

$logger = new Logger($isLookback ? 'SyncCdrLookback' : 'SyncCdr', 'ModuleTelfinPbx');

// Необработанное исключение в cron-скрипте не должно приводить к авто-отключению модуля.
set_exception_handler(static function (\Throwable $e) use ($logger) {
    $logger->writeError([
        'exception' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString(),
    ], 'Uncaught exception in synchCdr.php');
    exit(1);
});

/**
 * Single-instance guard на flock: основной проход, lookback и дозагрузка записей работают с одной
 * таблицей и не должны пересекаться. Основной проход при занятой блокировке просто выходит
 * (через минуту будет следующий), lookback ждёт до $waitSec (оба стартуют в 0/30 минут часа).
 *
 * @return resource|null
 */
function telfinAcquireLock(string $file, int $waitSec)
{
    $fp = @fopen($file, 'c');
    if ($fp === false) {
        return null;
    }
    $deadline = time() + $waitSec;
    do {
        if (flock($fp, LOCK_EX | LOCK_NB)) {
            return $fp;
        }
        sleep(1);
    } while (time() < $deadline);
    fclose($fp);
    return null;
}

/**
 * Карта «короткий добавочный → имя сотрудника» с файловым кэшем (TTL 1 ч). При ошибке API
 * используется устаревший кэш: имена — косметика, из-за них синхронизация не останавливается.
 */
function telfinExtensionNames(TelfinApi $api, string $clientId): array
{
    $file = TELFIN_CACHE_DIR . '/extensions-' . preg_replace('/\D+/', '', $clientId) . '.json';
    $cached = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (is_array($cached) && (time() - (int)@filemtime($file)) < TELFIN_EXTENSIONS_TTL_SEC) {
        return $cached;
    }
    $list = $api->getExtensions($clientId);
    if (!is_array($list)) {
        return is_array($cached) ? $cached : [];
    }
    $names = [];
    foreach ($list as $ext) {
        if (!is_array($ext) || empty($ext['name'])) {
            continue;
        }
        $label = trim((string)($ext['label'] ?? ''));
        if ($label !== '') {
            $names[TelfinCdrHelper::shortExtension((string)$ext['name'])] = $label;
        }
    }
    if (!is_dir(TELFIN_CACHE_DIR)) {
        @mkdir(TELFIN_CACHE_DIR, 0700, true);
    }
    @file_put_contents($file, json_encode($names, JSON_UNESCAPED_UNICODE));
    return $names;
}

/**
 * Скачивает запись разговора строки во временный файл и атомарно переносит в каталог записей.
 * Заполняет recordingfile/tf_rec_status/tf_rec_attempts в $row.
 */
function telfinDownloadRecord(array &$row, TelfinApi $api, string $clientId, Logger $logger): bool
{
    $filename = Storage::getMonitorDir() . TelfinCdrHelper::recordRelativePath($row);
    if (is_file($filename) && filesize($filename) > 0) {
        $row['recordingfile'] = $filename;
        $row['tf_rec_status'] = TelfinCdrHelper::REC_OK;
        return true;
    }
    $url = (string)($row['tf_storage_url'] ?? '');
    if ($url === '' && !empty($row['tf_record_uuid'])) {
        $url = $api->getRecordStorageUrl($clientId, (string)$row['tf_record_uuid']);
        $row['tf_storage_url'] = $url;
    }
    $ok = false;
    if ($url !== '') {
        Util::mwMkdir(dirname($filename));
        $tmp = $filename . '.part.' . getmypid() . '.' . uniqid('', true);
        $ok = $api->downloadToFile($url, $tmp) && @rename($tmp, $filename);
        if (!$ok) {
            @unlink($tmp);
        }
    }
    if ($ok) {
        $row['recordingfile'] = $filename;
        $row['tf_rec_status'] = TelfinCdrHelper::REC_OK;
        return true;
    }
    $attempts = (int)($row['tf_rec_attempts'] ?? 0) + 1;
    $row['tf_rec_attempts'] = (string)$attempts;
    $row['tf_rec_status'] = $attempts >= TELFIN_RETRY_MAX_ATTEMPTS ? TelfinCdrHelper::REC_FAILED : TelfinCdrHelper::REC_PENDING;
    $logger->writeError([
        'uniqueid' => $row['UNIQUEID'],
        'record_uuid' => $row['tf_record_uuid'] ?? '',
        'attempt' => $attempts,
        'error' => $api->lastError,
    ], 'Record download failed');
    return false;
}

/**
 * Пересоздаёт строку (новый id → 1С получит её снова) либо создаёт новую.
 *
 * Сначала вставка, затем удаление старой строки: так новый id гарантированно больше старого
 * даже без AUTOINCREMENT в SQLite (иначе удалённый максимальный id мог бы переиспользоваться,
 * и 1С, уже прошедшая этот offset, не получила бы обновление).
 */
function telfinSaveRow(array $row, ?CallHistory $existing, Logger $logger): bool
{
    try {
        $record = new CallHistory();
        foreach ($row as $key => $value) {
            if ($key !== 'id' && property_exists($record, $key)) {
                $record->$key = $value;
            }
        }
        if ($record->save()) {
            if ($existing !== null) {
                $existing->delete();
            }
            return true;
        }
        $logger->writeError(['messages' => $record->getMessages(), 'uniqueid' => $row['UNIQUEID']], 'Fail save CDR');
    } catch (\Throwable $e) {
        $logger->writeError(['exception' => $e->getMessage(), 'uniqueid' => $row['UNIQUEID']], 'Exception save CDR');
    }
    return false;
}

/**
 * Публикация строк в CDR ядра MikoPBX (WorkerCallEvents → insert_cdr, upsert по UNIQUEID).
 */
function telfinPublish(BeanstalkClient $client, array &$rows, bool $force = false): void
{
    if (empty($rows) || (!$force && count($rows) < 10)) {
        return;
    }
    $client->publish(json_encode(['action' => 'insert_cdr', 'rows' => $rows]), WorkerCallEvents::class);
    $rows = [];
}

// ---------------------------------------------------------------------------------------------

$lock = telfinAcquireLock(TELFIN_LOCK_FILE, $isLookback ? 55 : 0);
if ($lock === null) {
    echo 'Process exists...' . PHP_EOL;
    exit(12);
}

$settings = ModuleTelfinPbx::findFirst();
if (!$settings || empty($settings->appId) || empty($settings->appSecret)) {
    echo 'empty settings' . PHP_EOL;
    exit(1);
}

$gap = (int)$settings->gap;
$downloadEnabled = (int)$settings->downloadRecordings === 1;
$excluded = TelfinCdrHelper::parseExcludedNumbers((string)$settings->excludedNumbers);

$api = new TelfinApi((string)$settings->apiHost, (string)$settings->appId, (string)$settings->appSecret, $logger);
$clientId = $api->getClientId();
if ($clientId === '') {
    $settings->lastError = $api->lastError;
    $settings->save();
    $logger->writeError($api->lastError, 'Cannot resolve client_id');
    exit(1);
}
$extensionNames = telfinExtensionNames($api, $clientId);

$depthDays = TelfinCdrHelper::parseDepthDays($settings->initialDays);
$now = (new DateTimeImmutable('now'))->modify('-' . TELFIN_SYNC_LAG_MINUTES . ' minutes');
if ($isLookback) {
    $windowStart = (new DateTimeImmutable('now'))->modify('-' . $lookbackMinutes . ' minutes');
} elseif (!empty($settings->offset)) {
    $windowStart = (new DateTimeImmutable((string)$settings->offset))->modify('-' . TELFIN_SYNC_OVERLAP_MINUTES . ' minutes');
} elseif ($depthDays !== null) {
    // Первичная загрузка на заданную глубину.
    $windowStart = TelfinCdrHelper::historyLowerBound(new DateTimeImmutable('now'), $depthDays);
} else {
    // Глубина не задана — вся доступная история: ищем её начало.
    $windowStart = $api->findHistoryStart($clientId, new DateTimeImmutable('now'));
    if ($windowStart === null) {
        if ($api->lastError !== '') {
            $settings->lastError = mb_substr($api->lastError, 0, 500);
            $settings->save();
            $logger->writeError($api->lastError, 'Cannot find history start');
            exit(1);
        }
        $windowStart = (new DateTimeImmutable('now'))->modify('-1 day');
    }
    $logger->writeInfo('Unlimited depth: history starts at ' . $windowStart->format('c'));
}
// Звонки старше заданной глубины не загружаются ни в одном режиме.
$windowStart = TelfinCdrHelper::clampWindowStart($windowStart, new DateTimeImmutable('now'), $depthDays);
$logger->writeInfo(sprintf('Start %s sync from %s, client %s, excluded: %s',
    $isLookback ? 'lookback' : 'main', $windowStart->format('c'), $clientId, implode(',', array_keys($excluded))));

$beanstalk = new BeanstalkClient(WorkerCallEvents::class);
$publishRows = [];
$stats = ['calls' => 0, 'excluded' => 0, 'unchanged' => 0, 'saved' => 0, 'rec_ok' => 0, 'rec_fail' => 0, 'pages' => 0];
$downloadsLeft = TELFIN_MAX_DOWNLOADS_PER_RUN;
$error = '';
$newOffset = null;

while ($windowStart < $now && $error === '') {
    $windowEnd = $windowStart->modify('+' . TELFIN_MAX_WINDOW_HOURS . ' hours');
    if ($windowEnd > $now) {
        $windowEnd = $now;
    }
    $dateFrom = TelfinApi::formatDate($windowStart);
    $dateTo = TelfinApi::formatDate($windowEnd);
    $lastInit = null;

    $page = 1;
    do {
        if ($stats['pages'] >= TELFIN_MAX_PAGES_PER_RUN) {
            // Бюджет исчерпан: фиксируем прогресс по последнему обработанному звонку.
            $error = 'page budget exhausted';
            break;
        }
        $calls = $api->getCallHistoryPage($clientId, $dateFrom, $dateTo, $page);
        $stats['pages']++;
        if ($calls === null) {
            $error = $api->lastError;
            break;
        }
        foreach ($calls as $call) {
            if (!is_array($call)) {
                continue;
            }
            $stats['calls']++;
            if (!empty($call['init_time_gmt'])) {
                $lastInit = TelfinCdrHelper::toLocal((string)$call['init_time_gmt'], 0);
            }
            if (TelfinCdrHelper::isCallExcluded($call, $excluded)) {
                $stats['excluded']++;
                continue;
            }
            $row = TelfinCdrHelper::buildCdrRow($call, $gap, $extensionNames);
            if ($row === null) {
                continue;
            }
            $existing = CallHistory::findFirst([
                'UNIQUEID=:id:',
                'bind' => ['id' => $row['UNIQUEID']],
            ]) ?: null;

            // Состояние записи переносим из уже сохранённой строки, если запись та же.
            $row['tf_rec_attempts'] = '0';
            if ($existing !== null && (string)$existing->tf_record_uuid === $row['tf_record_uuid']) {
                $row['tf_rec_attempts'] = (string)(int)$existing->tf_rec_attempts;
                if ($existing->tf_rec_status === TelfinCdrHelper::REC_OK
                    && !empty($existing->recordingfile) && file_exists($existing->recordingfile)) {
                    $row['recordingfile'] = $existing->recordingfile;
                    $row['tf_rec_status'] = TelfinCdrHelper::REC_OK;
                } elseif ($existing->tf_rec_status === TelfinCdrHelper::REC_FAILED) {
                    $row['tf_rec_status'] = TelfinCdrHelper::REC_FAILED;
                }
            }
            if ($row['tf_rec_status'] === TelfinCdrHelper::REC_PENDING && $downloadEnabled && $downloadsLeft > 0) {
                $downloadsLeft--;
                if (telfinDownloadRecord($row, $api, $clientId, $logger)) {
                    $stats['rec_ok']++;
                } else {
                    $stats['rec_fail']++;
                }
            }

            if ($existing !== null && !TelfinCdrHelper::isChanged($row, $existing->toArray())) {
                $stats['unchanged']++;
                if ((string)$existing->tf_rec_attempts !== $row['tf_rec_attempts']) {
                    // Неудачная попытка скачивания: для 1С ничего не изменилось — обновляем на месте.
                    $existing->tf_rec_attempts = $row['tf_rec_attempts'];
                    $existing->save();
                }
                continue;
            }
            if (telfinSaveRow($row, $existing, $logger)) {
                $stats['saved']++;
                $publishRows[] = TelfinCdrHelper::coreCdrRow($row);
                telfinPublish($beanstalk, $publishRows);
            }
        }
        $page++;
    } while (count($calls) >= TelfinApi::CALL_HISTORY_PAGE_SIZE);

    if ($error === '') {
        $newOffset = $windowEnd;
        $windowStart = $windowEnd;
    } elseif ($lastInit !== null) {
        // Частично обработанное окно: продолжим с последнего звонка (перекрытие добавит overlap).
        $newOffset = DateTimeImmutable::createFromMutable($lastInit);
    }
}
telfinPublish($beanstalk, $publishRows, true);

// Дозагрузка записей, скачивание которых ранее не удалось или не уложилось в бюджет.
if (!$isLookback && $downloadEnabled && $downloadsLeft > 0) {
    $retryBound = TelfinCdrHelper::historyLowerBound(new DateTimeImmutable('now'), $depthDays);
    $pending = CallHistory::find([
        'tf_rec_status=:status: AND start>=:start:',
        'bind' => [
            'status' => TelfinCdrHelper::REC_PENDING,
            // Без ограничения глубины — все отложенные (число попыток всё равно ограничено).
            'start' => $retryBound !== null ? $retryBound->format('Y-m-d H:i:s') : '0000-00-00',
        ],
        'order' => 'start',
        'limit' => $downloadsLeft,
    ]);
    foreach ($pending as $record) {
        $row = $record->toArray();
        unset($row['id']);
        if (telfinDownloadRecord($row, $api, $clientId, $logger)) {
            $stats['rec_ok']++;
            if (telfinSaveRow($row, $record, $logger)) {
                $publishRows[] = TelfinCdrHelper::coreCdrRow($row);
                telfinPublish($beanstalk, $publishRows);
            }
        } else {
            $stats['rec_fail']++;
            $record->tf_rec_attempts = $row['tf_rec_attempts'];
            $record->tf_rec_status = $row['tf_rec_status'];
            $record->save();
        }
    }
    telfinPublish($beanstalk, $publishRows, true);
}

if (!$isLookback) {
    if ($newOffset !== null) {
        $settings->offset = $newOffset->format('c');
    }
    $settings->lastError = ($error === '' || $error === 'page budget exhausted') ? '' : mb_substr($error, 0, 500);
    if ($error === '' || $error === 'page budget exhausted') {
        $settings->lastSyncAt = date('Y-m-d H:i:s');
    }
    $settings->save();
}

$logger->writeInfo($stats + ['offset' => (string)$settings->offset, 'error' => $error], 'Finished');
flock($lock, LOCK_UN);
exit($error === '' || $error === 'page budget exhausted' ? 0 : 11);
