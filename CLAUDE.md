# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Обзор проекта

Модуль интеграции MikoPBX с **Облачной АТС Телфин** (REST API `https://apiproxy.telphin.ru/api/ver1.0/`).
По cron загружает историю звонков и записи разговоров, сохраняет их в собственную таблицу `tf_cdr`,
публикует в CDR MikoPBX и отдаёт наружу (1С) через публичный REST-эндпоинт. Модуль **read-only**
по отношению к звонкам Телфин. Реалтайм-события / открытие карточки клиента в 1С **не реализованы**
(сознательно, на текущем этапе).

- **ID модуля:** `ModuleTelfinPbx`, неймспейс `Modules\ModuleTelfinPbx\`
- **MikoPBX Core:** >= 2020.2.757, PHP 7.4+/8.x, Phalcon 4/5 (через `Lib/MikoPBXVersion`)
- Аналоги, с которых снят каркас: `ModuleBeelinePbx` (cron + `CallHistory` + REST), `ModuleMegafonPbx`
  (фильтр номеров, обработка 1С).

## Telfin API

📖 Справка по используемым ресурсам — [`docs/telfin-api.md`](docs/telfin-api.md).
Первоисточник: <https://ringme-confluence.atlassian.net/wiki/spaces/Ringme/pages/1901920410>.

- Авторизация — OAuth2 `client_credentials` **доверенного (trusted)** приложения: `POST /oauth/token`
  (App ID + App Secret) → Bearer на ~3600 с, refresh-токена нет. Токен и `client_id` кэшируются в
  `/var/tmp/ModuleTelfinPbx/token-{md5(host|id|secret)}.json` (0600); при 401 — перевыпуск и один повтор.
- История: `GET /client/{client_id}/call_history/?start_datetime&end_datetime&order=asc&page&per_page=500`.
  Интервал и все `*_time_gmt` — **UTC**. Одна запись = один звонок (`call_uuid`), `cdr[]` — ноги
  (IVR, `flow=transfer`, обзвон очереди с `result=answered elsewhere` и т.п.).
- Записи: в ноге `cdr[]` есть `record_uuid` + `storage_url` (постоянная ссылка на `storage.telphin.ru`,
  без авторизации, не тратит лимит API). Fallback — `GET /client/{id}/record/{record_uuid}/storage_url/`.
- **Лимит**: на `/call_history/` — 400 запросов/час на клиента (заголовки `X-RateLimit-*`, при
  превышении 429 `rate_limit_exceeded` до конца часа). Отсюда бюджет страниц на запуск и кэши.
- Добавочные имеют вид `{client}*{ext}@sipproxy.telphin.ru` → в CDR кладётся короткий `ext`.
- Справочник имён: `GET /client/{id}/extension/` (поле `label`), кэш 1 ч в `/var/tmp/ModuleTelfinPbx/`.

## Архитектура

Один cron-скрипт `bin/synchCdr.php` (регистрирует `Lib/TelfinPbxConf::createCronTasks`):

- `*/1` — основной проход: окно `[offset − 30 мин, now − 1 мин]` (окна ≤ 7 суток, ≤ 40 страниц на запуск),
  на каждый звонок: фильтр номеров → `TelfinCdrHelper::buildCdrRow` → скачивание записи (≤ 300 за
  запуск) → upsert в `tf_cdr` → `insert_cdr` в beanstalk-тьюб `WorkerCallEvents`. В конце —
  дозагрузка строк `tf_rec_status=pending` (повтор до 10 попыток, затем `failed`). Двигает `offset`,
  пишет `lastSyncAt`/`lastError` (видны в UI).
- `*/30 … -- --lookback=720` — перечитывает 12 ч (длинные/поздно проиндексированные звонки), offset не трогает.
- Single-instance: `flock` на `/var/run/telfin-sync.lock`; lookback ждёт блокировку до 55 с.

REST: `GET /pbxcore/telfin-pbx/cdr?offset=X&limit=N` (noAuth) → XML `<history>` (`Lib/CdrXmlBuilder`,
формат общий с Megafon/Beeline), `id > offset ORDER BY id`, заголовки `X-MIN-OFFSET`/`X-MAX-OFFSET`.
Обработка 1С — исходники `onec/ЗагрузкаИсторииЗвонковTelfinPBX/` (копия `getHistory_fixed` из
ModuleMegafonPbx с путём `/pbxcore/telfin-pbx/cdr` и собственными UUID); собранный файл —
`ЗагрузкаИсторииЗвонковTelfinPBX.epf`. Сборка/разборка: `v8unpack -B onec/ЗагрузкаИсторииЗвонковTelfinPBX ЗагрузкаИсторииЗвонковTelfinPBX.epf`
(`-E` — обратно); после правок BSL пересобирать `.epf`.

| Класс | Роль |
|---|---|
| `Lib/TelfinApi` | HTTP-клиент: токен/кэш, `call_history`, `extension`, скачивание по `storage_url` |
| `Lib/TelfinCdrHelper` | Чистое преобразование call_history → строка CDR, фильтр номеров (тестируется) |
| `Lib/CdrXmlBuilder` | Чистая сборка XML для 1С (тестируется) |
| `Lib/TelfinPbxConf` | Cron-задачи, REST-маршрут |
| `Lib/RestAPI/GetController` | Выгрузка CDR в XML |
| `Models/ModuleTelfinPbx` → `m_ModuleTelfinPbx` | Настройки: `apiHost, appId, appSecret, offset, gap, downloadRecordings, excludedNumbers (600), initialDays (14, пусто — без ограничения), lastSyncAt, lastError` |
| `Models/CallHistory` → `tf_cdr` | Импортированные звонки + `tf_call_uuid, tf_record_uuid, tf_storage_url, tf_rec_status, tf_rec_attempts` |

## Ключевые решения

- **UNIQUEID/linkedid** = `fs-telfin-{call_uuid}`; префикс `fs-telfin-` — единственный признак своих
  строк (по нему фильтрует REST). Не менять.
- **Обновление строки = пересоздание с новым id** (сначала insert, потом delete старой): 1С читает по
  `id > offset` и обновит документ по `call_id`. Неизменённые звонки (`TelfinCdrHelper::COMPARED_FIELDS`)
  не перезаписываются и не публикуются повторно — overlap/lookback дешёвые.
- **Маппинг**: `flow=out` → src = добавочный, dst = внешний, `did` пустой (иначе в истории MikoPBX номер линии
  виден в колонке «Кому»);
  `flow=in` → src = внешний, dst = ответивший (`bridged_username`) либо цель последнего перевода
  (очередь), иначе добавочный-владелец (IVR); `did` = `did_number`, но пустой, если звонящий — сотрудник (`from_username` с `*`). ANSWERED только при
  `result=bridged` (или `answered` не на IVR/очереди). `answer` = `bridged_time_gmt`,
  `billsec` = `bridged_duration`, `duration` = hangup − init. Запись — нога ответившего добавочного,
  иначе самая крупная (в CDR одна запись на звонок).
- **Фильтр номеров** (`excludedNumbers`, по умолчанию `600` — добавочный Телфин, через который подключена
  сама MikoPBX; эти звонки уже есть в её CDR): исключает звонок, если номер — участник верхнего уровня
  (владелец/A/B/bridged/DID), адресат перевода или добавочный ответившей ноги. «Звонившие, но не
  ответившие» агенты очереди звонок **не** исключают. Короткие номера — точно, длинные — по 10 цифрам.
- **Глубина** (`initialDays`, по умолчанию 14 дней): звонки старше now − N дней не загружаются ни
  в одном режиме (`TelfinCdrHelper::clampWindowStart`). Пусто — без ограничения: при пустом offset
  `TelfinApi::findHistoryStart` ищет начало истории окнами по 59 дней назад (API: интервал < 2 мес.),
  до 3 пустых окон подряд, максимум ~5 лет.
- **Время**: UTC → часовой пояс PHP (PBX) автоматически; `gap` — только ручная коррекция.
- Записи: `Storage::getMonitorDir()/Y/m/d/H/fs-telfin-{call_uuid}.mp3`, скачивание во временный
  `.part.*` и атомарный `rename`. Перекодирование не делается (Телфин отдаёт валидный MP3 16 kbps).
- Логи: `{CORE_LOGS_DIR}/ModuleTelfinPbx/SyncCdr.log`, `SyncCdrLookback.log` (ротация 40 MB × 9).
  `Lib/Logger` делает urldecode — «+03:00» в логе видно как « 03:00», это косметика.

## Команды

```bash
php bin/synchCdr.php                    # основной проход (обычно cron)
php bin/synchCdr.php -- --lookback=720  # перечитать последние 12 ч
php tests/run.php                       # тесты чистой логики (без БД/сети/ядра)

# Сборка JS (src → public/assets/js)
docker run --rm -v "$PWD/..:/project/Extensions" ghcr.io/mikopbx/babel-compiler:latest \
  /project/Extensions/ModuleTelfinPbx/public/assets/js/src/module-telfin-pbx-index.js
```

Тестовый стенд: `serber@boffart.miko.ru`. Установка только через `files:upload` +
`modules:installFromPackage` (или UI), не копированием в `custom_modules/`.

## Общие конвенции модулей MikoPBX

См. раздел «Общие конвенции» в `../ModuleBeelinePbx/CLAUDE.md` — они полностью применимы
(Setup через `PbxExtensionSetupBase`, схема из аннотаций, CI `extension-publish.yml`,
`%ModuleVersion%`, REST-маршруты через `getPBXCoreRESTAdditionalRoutes`, cron-скрипты с
`require_once 'Globals.php'` и `set_exception_handler`, локализация ru/en, JS только в `src/`).
