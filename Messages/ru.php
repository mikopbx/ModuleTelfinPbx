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
    'repModuleTelfinPbx'                     => 'Интеграция с Облачной АТС Телфин - %repesent%',
    'mo_ModuleModuleTelfinPbx'               => 'Интеграция с Облачной АТС Телфин',
    'BreadcrumbModuleTelfinPbx'              => 'Интеграция с Облачной АТС Телфин',
    'SubHeaderModuleTelfinPbx'               => 'Загрузка истории звонков и записей разговоров',
    'module_telfin_pbx_headerConnection'     => 'Подключение к API Телфин',
    'module_telfin_pbx_headerImport'         => 'Загрузка истории',
    'module_telfin_pbx_headerExport'         => 'Выгрузка в 1С',
    'module_telfin_pbx_apiHost'              => 'Адрес API',
    'module_telfin_pbx_appId'                => 'App ID',
    'module_telfin_pbx_appSecret'            => 'App Secret',
    'module_telfin_pbx_appHint'              => 'Создайте в личном кабинете Телфин доверенное приложение (тип trusted, доступ Call API) на странице https://apiproxy.telphin.ru/app/register и укажите выданные App ID и App Secret.',
    'module_telfin_pbx_lastSyncAt'           => 'Последняя успешная синхронизация',
    'module_telfin_pbx_lastError'            => 'Ошибка синхронизации',
    'module_telfin_pbx_notSyncedYet'         => 'Синхронизация ещё не выполнялась (запускается каждую минуту)',
    'module_telfin_pbx_offset'               => 'История загружена по',
    'module_telfin_pbx_downloadRecordings'   => 'Загружать записи разговоров',
    'module_telfin_pbx_excludedNumbers'      => 'Исключённые номера (не загружать)',
    'module_telfin_pbx_excludedNumbersHint'  => 'Звонки, в которых участвует любой из перечисленных номеров, не загружаются. Укажите здесь добавочный Телфин, через который подключена MikoPBX (по умолчанию 600): такие звонки уже есть в истории MikoPBX. По одному номеру в строке (также через запятую или точку с запятой). Короткие номера сравниваются точно, длинные — по последним 10 цифрам.',
    'module_telfin_pbx_initialDays'          => 'Глубина загрузки истории, дней',
    'module_telfin_pbx_initialDaysHint'      => 'Звонки старше указанного числа дней не загружаются (по умолчанию 14). Пустое значение — без ограничения: при первой загрузке будет загружена вся доступная история (до 5 лет), это может занять несколько часов и много места под записи.',
    'module_telfin_pbx_gap'                  => 'Коррекция времени, часов',
    'module_telfin_pbx_timeHint'             => 'Время звонков Телфин переводится из UTC в часовой пояс MikoPBX автоматически; коррекция нужна только при неверно настроенном часовом поясе.',
    'module_telfin_pbx_restHint'             => 'Загруженная история отдаётся в 1С через REST-запрос (без авторизации — ограничьте доступ сетевыми средствами):',
    'module_telfin_pbxValidateValueIsEmpty'  => 'Проверьте поле, оно не заполнено',
    'module_telfin_pbxValidateInitialDays'   => 'Глубина загрузки — целое число от 1 до 3650 или пусто',
    'module_telfin_pbxValidateGap'           => 'Коррекция времени — целое число от -12 до 12',
    'module_telfin_pbxConnected'             => 'Модуль подключен',
    'module_telfin_pbxDisconnected'          => 'Модуль отключен',
    'module_telfin_pbxUpdateStatus'          => 'Обновление статуса',
];
