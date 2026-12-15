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

namespace Modules\ModuleTelfinPbx\Models;

use MikoPBX\Modules\Models\ModulesModelsBase;

/**
 * Настройки модуля интеграции с Облачной АТС Телфин.
 *
 * Таблица: m_ModuleTelfinPbx
 */
class ModuleTelfinPbx extends ModulesModelsBase
{
    /**
     * @Primary
     * @Identity
     * @Column(type="integer", nullable=false)
     */
    public $id;

    /**
     * Хост API Телфин (без схемы), по умолчанию apiproxy.telphin.ru.
     *
     * @Column(type="string", nullable=true, default="apiproxy.telphin.ru")
     */
    public $apiHost = 'apiproxy.telphin.ru';

    /**
     * App ID доверенного (trusted) приложения АТС.
     *
     * @Column(type="string", nullable=true, default="")
     */
    public $appId = '';

    /**
     * App Secret доверенного (trusted) приложения АТС.
     *
     * @Column(type="string", nullable=true, default="")
     */
    public $appSecret = '';

    /**
     * Правая граница последнего успешно синхронизированного окна (Y-m-d\TH:i:sP).
     *
     * @Column(type="string", nullable=true, default="")
     */
    public $offset = '';

    /**
     * Дополнительный сдвиг времени в часах. Время Телфин приходит в UTC и переводится
     * в часовой пояс PBX автоматически; gap нужен только для ручной коррекции.
     *
     * @Column(type="string", nullable=true, default="0")
     */
    public $gap = '0';

    /**
     * Скачивать ли записи разговоров (1 — да, 0 — только история).
     *
     * @Column(type="integer", default="1", nullable=true)
     */
    public $downloadRecordings = '1';

    /**
     * Чёрный список номеров: звонки, в которых участвует любой из номеров, не импортируются.
     * По умолчанию 600 — добавочный Телфин, через который подключена сама MikoPBX
     * (такие звонки уже есть в CDR MikoPBX).
     *
     * @Column(type="string", nullable=true, default="600")
     */
    public $excludedNumbers = '600';

    /**
     * Глубина загрузки истории, дней (по умолчанию 14). Звонки старше now − N дней не загружаются
     * ни в одном режиме; пусто — без ограничения (при первичной загрузке ищется начало истории).
     *
     * @Column(type="string", nullable=true, default="14")
     */
    public $initialDays = '14';

    /**
     * Время последней успешной синхронизации (Y-m-d H:i:s, локальное). Заполняет cron.
     *
     * @Column(type="string", nullable=true, default="")
     */
    public $lastSyncAt = '';

    /**
     * Текст последней ошибки синхронизации (пусто — ошибок нет). Заполняет cron, показывается в UI.
     *
     * @Column(type="string", nullable=true, default="")
     */
    public $lastError = '';

    public function initialize(): void
    {
        $this->setSource('m_ModuleTelfinPbx');
        parent::initialize();
    }
}
