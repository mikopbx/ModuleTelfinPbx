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

use DateTime;
use DateTimeZone;

/**
 * Чистые преобразования записи истории вызовов Телфин (/client/{id}/call_history/) в строку CDR MikoPBX.
 *
 * Класс намеренно не обращается к БД/сети — это упрощает модульное тестирование.
 *
 * Модель данных Телфин: одна запись call_history = один звонок (call_uuid); массив cdr[] —
 * составные части (ноги) вызова: вход в IVR, перевод (flow=transfer), обзвон агентов очереди и т.д.
 * Модуль строит одну строку CDR на звонок; запись разговора берётся из ноги с record_uuid.
 */
class TelfinCdrHelper
{
    /**
     * Префикс UNIQUEID/linkedid — единственный признак «своих» строк в общей CDR MikoPBX.
     */
    public const UNIQUEID_PREFIX = 'fs-telfin-';

    /**
     * Аккаунт-маркер источника.
     */
    public const FROM_ACCOUNT = 'fs-telfin';

    /**
     * Статусы загрузки записи разговора (поле tf_rec_status).
     */
    public const REC_NONE = 'none';       // записи нет (пропущенный звонок / запись выключена)
    public const REC_PENDING = 'pending'; // запись есть у Телфин, ещё не скачана (или скачивание не удалось)
    public const REC_OK = 'ok';           // mp3 сохранён, recordingfile заполнен
    public const REC_FAILED = 'failed';   // исчерпаны попытки скачивания

    /**
     * Поля строки, которые сравниваются при повторной синхронизации: если ни одно не изменилось,
     * строка не перезаписывается и повторно не публикуется (ни в CDR ядра, ни для 1С).
     */
    public const COMPARED_FIELDS = [
        'start', 'answer', 'endtime', 'did', 'src_num', 'src_name', 'dst_num', 'dst_name',
        'duration', 'billsec', 'disposition', 'recordingfile', 'tf_rec_status',
    ];

    /**
     * Короткий номер из имени Телфин: «05262*576@sipproxy.telphin.ru» → «576», «05262*576» → «576».
     * Номер без «*» (внешний) возвращается без домена как есть.
     */
    public static function shortExtension(string $name): string
    {
        $name = trim($name);
        $at = strpos($name, '@');
        if ($at !== false) {
            $name = substr($name, 0, $at);
        }
        $star = strrpos($name, '*');
        if ($star !== false) {
            $name = substr($name, $star + 1);
        }
        return $name;
    }

    /**
     * Является ли имя внутренним номером Телфин (вида «{client}*{ext}»).
     */
    public static function isInternal(string $name): bool
    {
        return strpos($name, '*') !== false;
    }

    /**
     * Нормализует внешний номер: только цифры, 10 цифр → 7XXXXXXXXXX, 8XXXXXXXXXX → 7XXXXXXXXXX.
     * Короткие номера возвращаются как есть (только цифры).
     */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen($digits) === 10) {
            return '7' . $digits;
        }
        if (strlen($digits) === 11 && $digits[0] === '8') {
            return '7' . substr($digits, 1);
        }
        return $digits;
    }

    /**
     * Номер участника для CDR: внутренний → короткий добавочный, внешний → нормализованный.
     */
    public static function partyNumber(?string $username): string
    {
        $username = (string)$username;
        if ($username === '') {
            return '';
        }
        if (self::isInternal($username)) {
            return self::shortExtension($username);
        }
        return self::normalizePhone($username);
    }

    /**
     * Разбирает строку чёрного списка номеров в набор для сравнения.
     *
     * Разделители: перевод строки, запятая, точка с запятой (пробел — нет, иначе
     * «8 (919) 407-11-11» развалится на короткие токены). Для каждого номера:
     *   - длинный (>=10 цифр) — по последним 10 цифрам (внешние номера),
     *   - короткий (<10 цифр) — как есть (добавочные, напр. 600).
     *
     * @return array<string,bool>
     */
    public static function parseExcludedNumbers(string $raw): array
    {
        $excluded = [];
        foreach (preg_split('/[\r\n,;]+/', $raw) as $token) {
            $digits = preg_replace('/\D+/', '', (string)$token);
            if ($digits === '') {
                continue;
            }
            $key = strlen($digits) >= 10 ? substr($digits, -10) : $digits;
            $excluded[$key] = true;
        }
        return $excluded;
    }

    /**
     * Попадает ли номер (в любом формате Телфин) в чёрный список.
     */
    public static function isNumberExcluded(?string $number, array $excluded): bool
    {
        $number = (string)$number;
        if ($number === '' || empty($excluded)) {
            return false;
        }
        $digits = preg_replace('/\D+/', '', self::partyNumber($number));
        if ($digits === '') {
            return false;
        }
        if (isset($excluded[$digits])) {
            return true;
        }
        return strlen($digits) >= 10 && isset($excluded[substr($digits, -10)]);
    }

    /**
     * Участвует ли в звонке исключённый номер.
     *
     * Проверяются участники звонка верхнего уровня (добавочный-владелец, A, B, соединённый абонент,
     * DID), адресаты переводов (ноги flow=transfer) и добавочные ног, которые сами ответили на вызов.
     * Ноги обзвона очереди, где добавочный лишь «звонил» и не ответил (not answered /
     * answered elsewhere), звонок НЕ исключают: иначе добавочный, состоящий в очереди
     * (например, транк на MikoPBX), «съедал» бы чужие звонки этой очереди.
     *
     * @param array              $call     запись call_history
     * @param array<string,bool> $excluded набор из parseExcludedNumbers()
     */
    public static function isCallExcluded(array $call, array $excluded): bool
    {
        if (empty($excluded)) {
            return false;
        }
        $candidates = [
            $call['extension_name'] ?? '',
            $call['from_username'] ?? '',
            $call['to_username'] ?? '',
            $call['bridged_username'] ?? '',
            $call['did_number'] ?? '',
        ];
        foreach (($call['cdr'] ?? []) as $leg) {
            if (!is_array($leg)) {
                continue;
            }
            if (($leg['flow'] ?? '') === 'transfer') {
                $candidates[] = $leg['dest_number'] ?? '';
            }
            if (($leg['result'] ?? '') === 'answered') {
                $candidates[] = $leg['extension_name'] ?? '';
            }
        }
        foreach ($candidates as $number) {
            if (self::isNumberExcluded((string)$number, $excluded)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Был ли звонок отвечен сотрудником.
     *
     * result верхнего уровня: bridged — соединён с сотрудником/абонентом; answered — отвечен,
     * но не обязательно оператором (IVR, очередь). Ответ одного IVR/очереди для 1С — пропущенный.
     */
    public static function isAnswered(array $call): bool
    {
        $result = (string)($call['result'] ?? '');
        if ($result === 'bridged') {
            return true;
        }
        if ($result === 'answered') {
            $type = (string)($call['extension_type'] ?? '');
            return !in_array($type, ['ivr', 'queue'], true);
        }
        return false;
    }

    /**
     * Добавочный сотрудника, к которому относится звонок (короткий номер).
     * Для отвеченного входящего — тот, кто ответил (bridged_username), иначе — добавочный-владелец.
     */
    public static function employeeExtension(array $call): string
    {
        $flow = (string)($call['flow'] ?? '');
        $bridged = (string)($call['bridged_username'] ?? '');
        if ($flow === 'in' && $bridged !== '' && self::isInternal($bridged)) {
            return self::shortExtension($bridged);
        }
        if ($flow === 'out') {
            $from = (string)($call['from_username'] ?? '');
            if (self::isInternal($from)) {
                return self::shortExtension($from);
            }
        }
        if ($flow === 'in') {
            // Неотвеченный входящий, прошедший IVR: адресат последнего перевода (очередь/добавочный)
            // информативнее номера самого IVR.
            $lastTransfer = '';
            foreach (($call['cdr'] ?? []) as $leg) {
                if (is_array($leg) && ($leg['flow'] ?? '') === 'transfer' && !empty($leg['dest_number'])
                    && self::isInternal((string)$leg['dest_number'])) {
                    $lastTransfer = self::shortExtension((string)$leg['dest_number']);
                }
            }
            if ($lastTransfer !== '') {
                return $lastTransfer;
            }
        }
        return self::shortExtension((string)($call['extension_name'] ?? ''));
    }

    /**
     * Выбирает ногу с записью разговора.
     *
     * Предпочтение — нога добавочного сотрудника, к которому отнесён звонок; если такой нет —
     * самая крупная запись (при переводах их может быть несколько, в CDR MikoPBX кладётся одна).
     *
     * @return array|null нога cdr_response с непустым record_uuid или null
     */
    public static function pickRecordLeg(array $call): ?array
    {
        $employee = self::employeeExtension($call);
        $best = null;
        $bestSize = -1;
        foreach (($call['cdr'] ?? []) as $leg) {
            if (!is_array($leg) || empty($leg['record_uuid'])) {
                continue;
            }
            if ($employee !== '' && self::shortExtension((string)($leg['extension_name'] ?? '')) === $employee) {
                return $leg;
            }
            $size = (int)($leg['record_file_size'] ?? 0);
            if ($size > $bestSize) {
                $bestSize = $size;
                $best = $leg;
            }
        }
        return $best;
    }

    /**
     * Переводит время Телфин (UTC, «Y-m-d H:i:s[.cc]») в локальное время PBX с учётом gap (часы).
     */
    public static function toLocal(?string $gmt, int $gap, ?DateTimeZone $tz = null): ?DateTime
    {
        $gmt = trim((string)$gmt);
        if ($gmt === '') {
            return null;
        }
        try {
            $dt = new DateTime($gmt, new DateTimeZone('UTC'));
        } catch (\Throwable $e) {
            return null;
        }
        $dt->setTimezone($tz ?? new DateTimeZone(date_default_timezone_get()));
        if ($gap !== 0) {
            $dt->modify(($gap > 0 ? '+' : '') . $gap . ' hour');
        }
        return $dt;
    }

    /**
     * Строит строку CDR из записи call_history.
     *
     * @param array      $call           запись call_history
     * @param int        $gap            дополнительный сдвиг времени в часах
     * @param array      $extensionNames карта «короткий добавочный → имя сотрудника»
     * @param DateTimeZone|null $tz      часовой пояс PBX (по умолчанию — текущий PHP)
     * @return array|null массив полей CDR или null, если запись непригодна (нет call_uuid/времени)
     */
    public static function buildCdrRow(array $call, int $gap = 0, array $extensionNames = [], ?DateTimeZone $tz = null): ?array
    {
        $callUuid = (string)($call['call_uuid'] ?? '');
        $startAt = self::toLocal($call['init_time_gmt'] ?? null, $gap, $tz);
        if ($callUuid === '' || $startAt === null) {
            return null;
        }
        $endAt = self::toLocal($call['hangup_time_gmt'] ?? null, $gap, $tz) ?? clone $startAt;
        if ($endAt < $startAt) {
            $endAt = clone $startAt;
        }

        $answered = self::isAnswered($call);
        $answerAt = null;
        if ($answered) {
            $answerAt = self::toLocal($call['bridged_time_gmt'] ?? null, $gap, $tz)
                ?? self::toLocal($call['start_time_gmt'] ?? null, $gap, $tz)
                ?? clone $startAt;
        }

        $flow = (string)($call['flow'] ?? '');
        $employee = self::employeeExtension($call);
        $employeeName = (string)($extensionNames[$employee] ?? '');

        if ($flow === 'out') {
            $src = $employee;
            $srcName = (string)($call['from_screen_name'] ?? '') ?: $employeeName;
            $dst = self::partyNumber($call['to_username'] ?? '');
            $dstName = self::isInternal((string)($call['to_username'] ?? ''))
                ? (string)($extensionNames[$dst] ?? '') : '';
            // DID для исходящего не заполняем: в истории звонков MikoPBX он показывается
            // в колонке «Кому» и сбивает с толку (это номер линии, а не адресат).
            $did = '';
        } else {
            $src = self::partyNumber($call['from_username'] ?? '');
            $srcName = '';
            $dst = $employee;
            $dstName = $employeeName;
            // DID — номер линии, на которую пришёл внешний вызов. Если звонит сотрудник
            // (внутренний вызов, обратный звонок и т.п.), линии нет — поле оставляем пустым.
            $did = self::isInternal((string)($call['from_username'] ?? ''))
                ? '' : self::normalizePhone((string)($call['did_number'] ?? ''));
        }

        $uniqueId = self::UNIQUEID_PREFIX . $callUuid;
        $externalChan = 'PJSIP/telfin-' . $callUuid;
        $internalChan = 'PJSIP/telfin-' . $employee . '-' . $callUuid;

        $duration = max(0, $endAt->getTimestamp() - $startAt->getTimestamp());
        $billsec = 0;
        if ($answered) {
            $billsec = (int)($call['bridged_duration'] ?? 0);
            if ($billsec <= 0 && $answerAt !== null) {
                $billsec = max(0, $endAt->getTimestamp() - $answerAt->getTimestamp());
            }
        }

        $recordLeg = self::pickRecordLeg($call);

        return [
            'UNIQUEID' => $uniqueId,
            'linkedid' => $uniqueId,
            'start' => $startAt->format('Y-m-d H:i:s.v'),
            'answer' => $answerAt !== null ? $answerAt->format('Y-m-d H:i:s.v') : '',
            'endtime' => $endAt->format('Y-m-d H:i:s.v'),
            'did' => $did,
            'src_num' => $src,
            'src_name' => $srcName,
            'src_chan' => $flow === 'out' ? $internalChan : $externalChan,
            'dst_num' => $dst,
            'dst_name' => $dstName,
            'dst_chan' => $flow === 'out' ? $externalChan : $internalChan,
            'duration' => (string)$duration,
            'billsec' => (string)$billsec,
            'disposition' => $answered ? 'ANSWERED' : 'NOANSWER',
            'recordingfile' => '',
            'from_account' => self::FROM_ACCOUNT,
            'work_completed' => '1',
            'is_app' => '0',
            'transfer' => '0',
            'tf_call_uuid' => $callUuid,
            'tf_record_uuid' => $recordLeg ? (string)$recordLeg['record_uuid'] : '',
            'tf_storage_url' => $recordLeg ? (string)($recordLeg['storage_url'] ?? '') : '',
            'tf_rec_status' => $recordLeg ? self::REC_PENDING : self::REC_NONE,
        ];
    }

    /**
     * Глубина загрузки истории в днях из настройки: пусто — без ограничения (null),
     * иначе целое ≥ 1.
     */
    public static function parseDepthDays($raw): ?int
    {
        $raw = trim((string)$raw);
        if ($raw === '' || !preg_match('/^\d+$/', $raw)) {
            return null;
        }
        return max(1, (int)$raw);
    }

    /**
     * Нижняя граница загрузки истории: now − N дней; null — без ограничения.
     * Звонки старше границы модуль не загружает ни в одном режиме.
     */
    public static function historyLowerBound(\DateTimeImmutable $now, ?int $depthDays): ?\DateTimeImmutable
    {
        return $depthDays === null ? null : $now->modify('-' . $depthDays . ' days');
    }

    /**
     * Левая граница окна, не раньше границы глубины загрузки.
     */
    public static function clampWindowStart(\DateTimeImmutable $windowStart, \DateTimeImmutable $now, ?int $depthDays): \DateTimeImmutable
    {
        $bound = self::historyLowerBound($now, $depthDays);
        return ($bound !== null && $windowStart < $bound) ? $bound : $windowStart;
    }

    /**
     * Изменилась ли строка относительно уже сохранённой (по COMPARED_FIELDS).
     */
    public static function isChanged(array $new, array $old): bool
    {
        foreach (self::COMPARED_FIELDS as $field) {
            if ((string)($new[$field] ?? '') !== (string)($old[$field] ?? '')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Строка для публикации в CDR ядра (insert_cdr): без служебных полей модуля.
     */
    public static function coreCdrRow(array $row): array
    {
        unset($row['id'], $row['tf_call_uuid'], $row['tf_record_uuid'], $row['tf_storage_url'],
            $row['tf_rec_status'], $row['tf_rec_attempts']);
        return $row;
    }

    /**
     * Относительный путь файла записи внутри каталога записей: /Y/m/d/H/fs-telfin-{uuid}.mp3.
     */
    public static function recordRelativePath(array $row): string
    {
        $start = new DateTime((string)$row['start']);
        return $start->format('/Y/m/d/H/') . $row['UNIQUEID'] . '.mp3';
    }
}
