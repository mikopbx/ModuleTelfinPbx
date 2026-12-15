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

namespace Modules\ModuleTelfinPbx\App\Controllers;

use MikoPBX\AdminCabinet\Controllers\BaseController;
use MikoPBX\Modules\PbxExtensionUtils;
use Modules\ModuleTelfinPbx\App\Forms\ModuleTelfinPbxForm;
use Modules\ModuleTelfinPbx\Models\ModuleTelfinPbx;

class ModuleTelfinPbxController extends BaseController
{
    private $moduleUniqueID = 'ModuleTelfinPbx';
    private $moduleDir;

    /**
     * Поля, которыми владеет cron-скрипт: формой не редактируются.
     */
    private const SERVICE_FIELDS = ['id', 'offset', 'lastSyncAt', 'lastError'];

    public function initialize(): void
    {
        $this->moduleDir = PbxExtensionUtils::getModuleDir($this->moduleUniqueID);
        $this->view->logoImagePath = "{$this->url->get()}assets/img/cache/{$this->moduleUniqueID}/logo.svg";
        $this->view->submitMode = null;
        parent::initialize();
    }

    /**
     * Страница настроек модуля.
     */
    public function indexAction(): void
    {
        $footerCollection = $this->assets->collection('footerJS');
        $footerCollection->addJs('js/pbx/main/form.js', true);
        $footerCollection->addJs("js/cache/{$this->moduleUniqueID}/module-telfin-pbx-index.js", true);

        $headerCollectionCSS = $this->assets->collection('headerCSS');
        $headerCollectionCSS->addCss("css/cache/{$this->moduleUniqueID}/module-telfin-pbx.css", true);

        $settings = ModuleTelfinPbx::findFirst();
        if ($settings === null) {
            $settings = new ModuleTelfinPbx();
            $settings->save();
        }

        $this->view->downloadRecordings = (int)$settings->downloadRecordings === 1;
        $this->view->lastSyncAt = (string)$settings->lastSyncAt;
        $this->view->lastError = (string)$settings->lastError;
        $this->view->offset = (string)$settings->offset;
        $this->view->form = new ModuleTelfinPbxForm($settings);
        $this->view->pick("{$this->moduleDir}/App/Views/index");
    }

    /**
     * Сохранение настроек (AJAX).
     */
    public function saveAction(): void
    {
        $data = $this->request->getPost();
        $record = ModuleTelfinPbx::findFirst();
        if ($record === null) {
            $record = new ModuleTelfinPbx();
        }
        $credentialsChanged = false;
        $this->db->begin();
        foreach ($record as $key => $value) {
            if (in_array($key, self::SERVICE_FIELDS, true)) {
                continue;
            }
            if ($key === 'downloadRecordings') {
                // Fomantic 'get values' шлёт для выключенного чекбокса строку "false" —
                // включением считаем только явные truthy-значения.
                $raw = $data[$key] ?? '0';
                $record->$key = in_array($raw, ['1', 'on', 'true', true, 1], true) ? '1' : '0';
                continue;
            }
            if (array_key_exists($key, $data)) {
                $newValue = trim((string)$data[$key]);
                if (in_array($key, ['apiHost', 'appId', 'appSecret'], true) && $newValue !== (string)$value) {
                    $credentialsChanged = true;
                }
                $record->$key = $newValue;
            }
        }
        if ($credentialsChanged) {
            // Новые учётные данные — сбрасываем текст старой ошибки, cron проверит заново.
            $record->lastError = '';
        }

        if ($record->save() === false) {
            $this->flash->error(implode('<br>', $record->getMessages()));
            $this->view->success = false;
            $this->db->rollback();
            return;
        }

        $this->flash->success($this->translation->_('ms_SuccessfulSaved'));
        $this->view->success = true;
        $this->db->commit();
    }
}
