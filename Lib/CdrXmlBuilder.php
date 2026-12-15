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

/**
 * Сборка XML истории звонков для 1С (формат общий с ModuleMegafonPbx / ModuleBeelinePbx):
 *
 * <history>
 *   <history_record no="…" entire_id="…" line="…" line_number="…">
 *     <details call_id="…" status="ANSWER|CANCEL" … record_file="…" />
 *     <from ext="" number="…"></from>
 *     <to ext="" number="…"></to>
 *   </history_record>
 * </history>
 *
 * Чистый класс без БД — тестируется отдельно.
 */
class CdrXmlBuilder
{
    /**
     * @param array $rows строки CallHistory (toArray), упорядоченные по id
     * @return array{0:string,1:int} [xml, максимальный id среди переданных строк]
     */
    public static function build(array $rows): array
    {
        $maxId = 0;
        $xml = '<history>' . PHP_EOL;
        foreach ($rows as $data) {
            $maxId = max($maxId, (int)($data['id'] ?? 0));
            $linkedId = (string)($data['linkedid'] ?? '');
            if (strpos($linkedId, TelfinCdrHelper::UNIQUEID_PREFIX) !== 0) {
                continue;
            }
            $did = (string)($data['did'] ?? '');
            $xml .= sprintf(
                '<history_record no="%1$s" entire_id="%1$s" line="%2$s" line_number="%2$s">',
                self::e($linkedId),
                self::e($did)
            );
            $detailAttr = [
                'call_id' => $linkedId,
                'status' => ($data['disposition'] ?? '') === 'ANSWERED' ? 'ANSWER' : 'CANCEL',
                'call_flow' => '',
                'queue' => '',
                'start' => (string)($data['start'] ?? ''),
                'started' => self::iso($data['start'] ?? ''),
                'answered' => self::iso($data['answer'] ?? ''),
                'finished' => self::iso($data['endtime'] ?? ''),
                'duration' => (string)($data['duration'] ?? '0'),
                'conversation' => (string)($data['billsec'] ?? '0'),
                'record_file' => (string)($data['recordingfile'] ?? ''),
                'finish_cause' => 'Normal Clearing',
            ];
            $attributes = '';
            foreach ($detailAttr as $key => $val) {
                $attributes .= sprintf('%s="%s" ', $key, self::e($val));
            }
            $xml .= "<details $attributes/>";
            $xml .= sprintf('<from ext="" number="%s"></from>', self::e((string)($data['src_num'] ?? '')));
            $xml .= sprintf('<to ext="" number="%s"></to>', self::e((string)($data['dst_num'] ?? '')));
            $xml .= '</history_record>' . PHP_EOL;
        }
        $xml .= '</history>' . PHP_EOL;
        return [$xml, $maxId];
    }

    private static function iso($value): string
    {
        $value = (string)$value;
        if ($value === '') {
            return '';
        }
        try {
            return (new DateTime($value))->format('c');
        } catch (\Throwable $e) {
            return '';
        }
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
