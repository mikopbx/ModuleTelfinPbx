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

namespace Modules\ModuleTelfinPbx\Setup;

use MikoPBX\Modules\Setup\PbxExtensionSetupBase;

/**
 * Установщик/деинсталлятор модуля.
 *
 * Таблицы m_ModuleTelfinPbx (настройки) и tf_cdr (импортированная история) создаются
 * по аннотациям моделей.
 */
class PbxExtensionSetup extends PbxExtensionSetupBase
{
    /**
     * Создаёт структуру БД по аннотациям моделей, регистрирует модуль и пункт сайдбара.
     */
    public function installDB(): bool
    {
        $result = $this->createSettingsTableByModelsAnnotations();
        if ($result) {
            $result = $this->registerNewModule();
        }
        if ($result) {
            $result = $this->addToSidebar();
        }
        return $result;
    }
}
