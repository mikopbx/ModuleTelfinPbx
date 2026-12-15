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

use MikoPBX\Core\System\Util;
use MikoPBX\Modules\Config\ConfigClass;
use Modules\ModuleTelfinPbx\Lib\RestAPI\GetController;

class TelfinPbxConf extends ConfigClass
{
    /**
     * Регистрирует cron-задачи модуля.
     *
     * @param array $tasks
     */
    public function createCronTasks(&$tasks): void
    {
        if (!is_array($tasks)) {
            return;
        }
        $syncCdrPath = $this->moduleDir . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'synchCdr.php';
        $phpPath = Util::which('php');
        // Основной проход: скользящее окно истории + скачивание записей, двигает offset.
        $tasks[] = "*/1 * * * * $phpPath -f $syncCdrPath > /dev/null 2> /dev/null\n";
        // Дозагрузка за 12 часов: длинные/отложенные звонки, появившиеся в истории Телфин
        // уже после ухода основного окна вперёд. Offset не двигает.
        $tasks[] = "*/30 * * * * $phpPath -f $syncCdrPath -- --lookback=720 > /dev/null 2> /dev/null\n";
    }

    /**
     * Дополнительные REST-маршруты модуля.
     *
     * Публичный (noAuth) эндпоинт выгрузки CDR для внешних потребителей (1С) —
     * доступ ограничивать сетевыми средствами.
     */
    public function getPBXCoreRESTAdditionalRoutes(): array
    {
        return [
            [GetController::class, 'getDataAction', '/pbxcore/telfin-pbx/cdr', 'get', '/', true],
        ];
    }
}
