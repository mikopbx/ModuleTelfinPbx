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
 * История звонков, импортированная из Телфин (одна строка — один звонок call_uuid).
 *
 * Таблица: tf_cdr. Источник для REST-выгрузки в 1С (GET /pbxcore/telfin-pbx/cdr):
 * 1С читает строки по возрастанию id, поэтому изменённая строка (например, появилась запись
 * разговора) пересоздаётся с новым id — так 1С получает обновление.
 *
 * @Indexes(
 *     [name='UNIQUEID', columns=['UNIQUEID'], type=''],
 *     [name='start', columns=['start'], type=''],
 *     [name='tf_rec_status', columns=['tf_rec_status'], type='']
 * )
 */
class CallHistory extends ModulesModelsBase
{
    /**
     * @Primary
     * @Identity
     * @Column(type="integer", nullable=false)
     */
    public $id;

    /**
     * Время начала звонка.
     * @Column(type="string", nullable=true)
     */
    public ?string $start = '';

    /**
     * Время завершения звонка.
     * @Column(type="string", nullable=true)
     */
    public ?string $endtime = '';

    /**
     * Время ответа на звонок.
     * @Column(type="string", nullable=true)
     */
    public ?string $answer = '';

    /**
     * Исходящий канал.
     * @Column(type="string", nullable=true)
     */
    public ?string $src_chan = '';

    /**
     * Номер источника.
     * @Column(type="string", nullable=true)
     */
    public ?string $src_num = '';

    /**
     * Имя источника (для строк Телфин — имя сотрудника при исходящем звонке).
     * @Column(type="string", nullable=true)
     */
    public ?string $src_name = '';

    /**
     * Канал назначения.
     * @Column(type="string", nullable=true)
     */
    public ?string $dst_chan = '';

    /**
     * Номер назначения.
     * @Column(type="string", nullable=true)
     */
    public ?string $dst_num = '';

    /**
     * Имя назначения (для строк Телфин — имя сотрудника при входящем звонке).
     * @Column(type="string", nullable=true)
     */
    public ?string $dst_name = '';

    /**
     * Уникальный идентификатор звонка (fs-telfin-{call_uuid}).
     * @Column(type="string", nullable=true)
     */
    public ?string $UNIQUEID = '';

    /**
     * Связанный идентификатор звонка.
     * @Column(type="string", nullable=true)
     */
    public ?string $linkedid = '';

    /**
     * DID (номер, на который поступил входящий звонок).
     * @Column(type="string", nullable=true)
     */
    public ?string $did = '';

    /**
     * Результат звонка (ANSWERED/NOANSWER).
     * @Column(type="string", nullable=true)
     */
    public ?string $disposition = '';

    /**
     * Путь к файлу записи разговора.
     * @Column(type="string", nullable=true)
     */
    public ?string $recordingfile = '';

    /**
     * Аккаунт источника (fs-telfin).
     * @Column(type="string", nullable=true)
     */
    public ?string $from_account = '';

    /**
     * Аккаунт назначения.
     * @Column(type="string", nullable=true)
     */
    public ?string $to_account = '';

    /**
     * Статус дозвона.
     * @Column(type="string", nullable=true)
     */
    public ?string $dialstatus = '';

    /**
     * Имя приложения.
     * @Column(type="string", nullable=true)
     */
    public ?string $appname = '';

    /**
     * Признак перевода звонка.
     * @Column(type="integer", nullable=true)
     */
    public ?string $transfer = '';

    /**
     * Признак приложения.
     * @Column(type="string", length=1, nullable=true)
     */
    public ?string $is_app = '';

    /**
     * Длительность звонка в секундах.
     * @Column(type="integer", nullable=true)
     */
    public ?string $duration = '';

    /**
     * Тарифицируемая длительность в секундах.
     * @Column(type="integer", nullable=true)
     */
    public ?string $billsec = '';

    /**
     * Признак завершённой обработки.
     * @Column(type="string", length=1, nullable=true)
     */
    public ?string $work_completed = '';

    /**
     * Идентификатор звонка источника.
     * @Column(type="string", nullable=true)
     */
    public ?string $src_call_id = '';

    /**
     * Идентификатор звонка назначения.
     * @Column(type="string", nullable=true)
     */
    public ?string $dst_call_id = '';

    /**
     * Расширенный идентификатор звонка.
     * @Column(type="string", nullable=true)
     */
    public ?string $verbose_call_id = '';

    /**
     * Признак трансферного звонка.
     * @Column(type="integer", nullable=true)
     */
    public ?string $a_transfer = '0';

    /**
     * call_uuid звонка в Телфин.
     * @Column(type="string", nullable=true)
     */
    public ?string $tf_call_uuid = '';

    /**
     * record_uuid выбранной записи разговора (пусто — записи нет).
     * @Column(type="string", nullable=true)
     */
    public ?string $tf_record_uuid = '';

    /**
     * Постоянная ссылка на файл записи в хранилище Телфин (скачивается без авторизации).
     * @Column(type="string", nullable=true)
     */
    public ?string $tf_storage_url = '';

    /**
     * Состояние загрузки записи: none | pending | ok | failed (см. TelfinCdrHelper::REC_*).
     * @Column(type="string", length=16, nullable=true)
     */
    public ?string $tf_rec_status = '';

    /**
     * Число неудачных попыток скачивания записи.
     * @Column(type="integer", nullable=true, default="0")
     */
    public ?string $tf_rec_attempts = '0';

    public function initialize(): void
    {
        $this->setSource('tf_cdr');
        parent::initialize();
    }
}
