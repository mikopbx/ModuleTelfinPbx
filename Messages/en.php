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

return [
    'repModuleTelfinPbx'                     => 'Telfin Cloud PBX integration - %repesent%',
    'mo_ModuleModuleTelfinPbx'               => 'Telfin Cloud PBX integration',
    'BreadcrumbModuleTelfinPbx'              => 'Telfin Cloud PBX integration',
    'SubHeaderModuleTelfinPbx'               => 'Call history and recordings import',
    'module_telfin_pbx_headerConnection'     => 'Telfin API connection',
    'module_telfin_pbx_headerImport'         => 'History import',
    'module_telfin_pbx_headerExport'         => 'Export to 1C',
    'module_telfin_pbx_apiHost'              => 'API host',
    'module_telfin_pbx_appId'                => 'App ID',
    'module_telfin_pbx_appSecret'            => 'App Secret',
    'module_telfin_pbx_appHint'              => 'Create a trusted application (type trusted, access Call API) at https://apiproxy.telphin.ru/app/register and enter the issued App ID and App Secret.',
    'module_telfin_pbx_lastSyncAt'           => 'Last successful sync',
    'module_telfin_pbx_lastError'            => 'Sync error',
    'module_telfin_pbx_notSyncedYet'         => 'Not synchronized yet (runs every minute)',
    'module_telfin_pbx_offset'               => 'History loaded up to',
    'module_telfin_pbx_downloadRecordings'   => 'Download call recordings',
    'module_telfin_pbx_excludedNumbers'      => 'Excluded numbers (do not import)',
    'module_telfin_pbx_excludedNumbersHint'  => 'Calls involving any of these numbers are not imported. Put here the Telfin extension MikoPBX is connected through (600 by default): such calls are already in the MikoPBX history. One number per line (comma or semicolon also work). Short numbers match exactly, long ones by the last 10 digits.',
    'module_telfin_pbx_initialDays'          => 'History depth, days',
    'module_telfin_pbx_initialDaysHint'      => 'Calls older than this number of days are not imported (14 by default). Empty — no limit: the first import loads all available history (up to 5 years), which may take hours and a lot of disk space for recordings.',
    'module_telfin_pbx_gap'                  => 'Time correction, hours',
    'module_telfin_pbx_timeHint'             => 'Telfin call times are converted from UTC to the MikoPBX time zone automatically; correction is only needed if the time zone is misconfigured.',
    'module_telfin_pbx_restHint'             => 'Imported history is served to 1C via REST (no authentication — restrict access by network means):',
    'module_telfin_pbxValidateValueIsEmpty'  => 'This field is required',
    'module_telfin_pbxValidateInitialDays'   => 'Depth must be an integer from 1 to 3650 or empty',
    'module_telfin_pbxValidateGap'           => 'Time correction must be an integer from -12 to 12',
    'module_telfin_pbxConnected'             => 'Module connected',
    'module_telfin_pbxDisconnected'          => 'Module disconnected',
    'module_telfin_pbxUpdateStatus'          => 'Updating status',
];
