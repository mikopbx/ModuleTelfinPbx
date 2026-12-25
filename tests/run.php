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
 * Модульные тесты чистой логики (без БД/сети/ядра MikoPBX): php tests/run.php
 *
 * Фикстуры tests/fixtures/call_history.json — реальные ответы GET /client/{id}/call_history/
 * Телфин с обезличенными номерами, именами и ссылками на записи.
 */

date_default_timezone_set('UTC');
require_once __DIR__ . '/../Lib/TelfinCdrHelper.php';
require_once __DIR__ . '/../Lib/CdrXmlBuilder.php';

use Modules\ModuleTelfinPbx\Lib\CdrXmlBuilder;
use Modules\ModuleTelfinPbx\Lib\TelfinCdrHelper as H;

$failures = 0;
$checks = 0;
function check(string $name, $expected, $actual): void
{
    global $failures, $checks;
    $checks++;
    if ($expected !== $actual) {
        $failures++;
        echo "FAIL: $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
    }
}

$fx = json_decode(file_get_contents(__DIR__ . '/fixtures/call_history.json'), true);
$msk = new DateTimeZone('Europe/Moscow');
$names = ['528' => 'Оператор 528', '576' => 'Оператор 576'];

// --- Нормализация номеров -------------------------------------------------------------------
check('short ext from extension_name', '576', H::shortExtension('05262*576@sipproxy.telphin.ru'));
check('short ext from username', '600', H::shortExtension('05262*600'));
check('external +7 → 7', '79000001000', H::partyNumber('+79000001000'));
check('external 8 → 7', '79161234567', H::partyNumber('8 (916) 123-45-67'));
check('external 10 digits → 7', '79161234567', H::partyNumber('9161234567'));
check('internal party', '300', H::partyNumber('05262*300'));

// --- Исходящий отвеченный с записью ---------------------------------------------------------
$row = H::buildCdrRow($fx['out_bridged'], 0, $names, $msk);
check('out: uniqueid', 'fs-telfin-' . $fx['out_bridged']['call_uuid'], $row['UNIQUEID']);
check('out: start (UTC→MSK)', '2026-12-01 08:02:20.000', $row['start']);
check('out: answer = bridged_time', '2026-12-01 08:02:40.000', $row['answer']);
check('out: endtime', '2026-12-01 08:03:05.000', $row['endtime']);
check('out: duration = hangup - init', '45', $row['duration']);
check('out: billsec = bridged_duration', '25', $row['billsec']);
check('out: disposition', 'ANSWERED', $row['disposition']);
check('out: src = short ext', '576', $row['src_num']);
check('out: src_name = from_screen_name', 'Сотрудник 1', $row['src_name']);
check('out: dst normalized', '79000001000', $row['dst_num']);
check('out: did empty for outgoing', '', $row['did']);
check('out: rec pending', H::REC_PENDING, $row['tf_rec_status']);
check('out: record uuid', '1115753-9E1699DBCD7F4140A2359AC2D2595F27', $row['tf_record_uuid']);
check('out: channels', 'PJSIP/telfin-576-' . $fx['out_bridged']['call_uuid'], $row['src_chan']);
check('out: recordingfile empty before download', '', $row['recordingfile']);

// gap сдвигает время поверх перевода в TZ.
$rowGap = H::buildCdrRow($fx['out_bridged'], -1, $names, $msk);
check('gap -1h', '2026-12-01 07:02:20.000', $rowGap['start']);

// --- Исходящий неуспешный --------------------------------------------------------------------
$row = H::buildCdrRow($fx['out_failed'], 0, $names, $msk);
check('failed: disposition', 'NOANSWER', $row['disposition']);
check('failed: answer empty', '', $row['answer']);
check('failed: billsec 0', '0', $row['billsec']);
check('failed: no record', H::REC_NONE, $row['tf_rec_status']);

// --- Входящий, ответил только IVR (для 1С — пропущенный) -------------------------------------
$row = H::buildCdrRow($fx['in_ivr_only'], 0, $names, $msk);
check('ivr only: NOANSWER', 'NOANSWER', $row['disposition']);
check('ivr only: src = caller', '79000001002', $row['src_num']);
check('ivr only: dst = last transfer target (queue)', '300', $row['dst_num']);
check('ivr only: did', '79000001001', $row['did']);

// Звонит сотрудник (from_username — добавочный), flow=in: DID не заполняется.
$internalIn = $fx['in_ivr_only'];
$internalIn['from_username'] = '05262*576@sipproxy.telphin.ru';
$row = H::buildCdrRow($internalIn, 0, $names, $msk);
check('employee caller: src = short ext', '576', $row['src_num']);
check('employee caller: did empty', '', $row['did']);

// --- Входящий через IVR → очередь, ответил агент 528 -----------------------------------------
$row = H::buildCdrRow($fx['in_queue_bridged'], 0, $names, $msk);
check('queue: ANSWERED', 'ANSWERED', $row['disposition']);
check('queue: dst = answering agent', '528', $row['dst_num']);
check('queue: dst_name from extension list', 'Оператор 528', $row['dst_name']);
check('queue: answer = bridged_time', '2026-12-01 08:33:43.000', $row['answer']);
check('queue: billsec', '9', $row['billsec']);
check('queue: duration', '35', $row['duration']);
check('queue: record from agent leg', '1012076-9EB98332E29A4E10ADFA472E9E7D6A37', $row['tf_record_uuid']);
check('queue: chan internal', 'PJSIP/telfin-528-' . $fx['in_queue_bridged']['call_uuid'], $row['dst_chan']);

// --- Фильтр номеров (600 — добавочный MikoPBX) ----------------------------------------------
$ex600 = H::parseExcludedNumbers("600");
check('600: bridged to MikoPBX excluded', true, H::isCallExcluded($fx['in_to_600_bridged'], $ex600));
check('600: transferred to MikoPBX, unanswered — excluded', true, H::isCallExcluded($fx['in_to_600_missed'], $ex600));
check('600: unrelated outgoing kept', false, H::isCallExcluded($fx['out_bridged'], $ex600));
check('600: unrelated queue call kept', false, H::isCallExcluded($fx['in_queue_bridged'], $ex600));
check('empty list excludes nothing', false, H::isCallExcluded($fx['in_to_600_bridged'], []));
// Агент очереди 777 только «звонил» (answered elsewhere) — звонок ему не принадлежит.
check('ringing-only queue member not excluded', false, H::isCallExcluded($fx['in_queue_bridged'], H::parseExcludedNumbers('777')));
check('answering agent excluded', true, H::isCallExcluded($fx['in_queue_bridged'], H::parseExcludedNumbers('528')));
check('external number by last 10 digits', true, H::isCallExcluded($fx['out_bridged'], H::parseExcludedNumbers('8 (900) 000-10-00')));
check('parse list separators', ['600' => true, '9000001000' => true, '101' => true],
    H::parseExcludedNumbers("600\n+7 900 000-10-00; 101,"));

// --- Сравнение строк ------------------------------------------------------------------------
$a = H::buildCdrRow($fx['out_bridged'], 0, $names, $msk);
$b = $a;
check('unchanged row', false, H::isChanged($a, $b + ['id' => 5, 'tf_rec_attempts' => '3']));
$b['recordingfile'] = '/storage/x.mp3';
check('changed recordingfile', true, H::isChanged($a, $b));
check('int/string tolerant', false, H::isChanged(['duration' => '45'] + $a, ['duration' => 45] + $a));
check('core row has no module fields', false, array_key_exists('tf_record_uuid', H::coreCdrRow($a)));
check('record path', '/2026/12/01/08/fs-telfin-' . $fx['out_bridged']['call_uuid'] . '.mp3', H::recordRelativePath($a));

// --- XML для 1С -----------------------------------------------------------------------------
$rows = [
    ['id' => 7, 'linkedid' => 'other-123', 'did' => '', 'disposition' => 'ANSWERED', 'start' => '2026-12-01 08:00:00.000',
        'answer' => '', 'endtime' => '2026-12-01 08:00:10.000', 'duration' => 10, 'billsec' => 0,
        'recordingfile' => '', 'src_num' => '1', 'dst_num' => '2'],
    $a + ['id' => 9],
];
$rows[1]['src_num'] = '5"76<&';
[$xml, $maxId] = CdrXmlBuilder::build($rows);
check('xml max id includes foreign rows', 9, $maxId);
check('xml skips foreign rows', false, strpos($xml, 'other-123') !== false);
check('xml well-formed', true, simplexml_load_string($xml) !== false);
$doc = simplexml_load_string($xml);
check('xml record count', 1, count($doc->history_record));
check('xml escaped number', '5"76<&', (string)$doc->history_record[0]->from['number']);
check('xml status', 'ANSWER', (string)$doc->history_record[0]->details['status']);
check('xml line empty for outgoing', '', (string)$doc->history_record[0]['line']);

// --- Глубина загрузки ----------------------------------------------------------------------
$now = new DateTimeImmutable('2026-12-15 11:52:00', $msk);
check('depth default 14', 14, H::parseDepthDays('14'));
check('depth empty = unlimited', null, H::parseDepthDays(''));
check('depth spaces = unlimited', null, H::parseDepthDays('  '));
check('depth 0 → 1', 1, H::parseDepthDays('0'));
check('bound 14 days', '2026-12-01 11:52:00', H::historyLowerBound($now, 14)->format('Y-m-d H:i:s'));
check('bound unlimited', null, H::historyLowerBound($now, null));
check('clamp older window', '2026-12-01 11:52:00',
    H::clampWindowStart(new DateTimeImmutable('2026-11-20 10:00:00', $msk), $now, 14)->format('Y-m-d H:i:s'));
check('keep newer window', '2026-12-15 09:00:00',
    H::clampWindowStart(new DateTimeImmutable('2026-12-15 09:00:00', $msk), $now, 14)->format('Y-m-d H:i:s'));
check('unlimited keeps window', '2020-01-01 00:00:00',
    H::clampWindowStart(new DateTimeImmutable('2020-01-01 00:00:00', $msk), $now, null)->format('Y-m-d H:i:s'));

echo "$checks checks, $failures failures\n";
exit($failures === 0 ? 0 : 1);
