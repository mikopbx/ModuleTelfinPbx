# Telfin REST API — используемые ресурсы

Источник: <https://ringme-confluence.atlassian.net/wiki/spaces/Ringme/pages/1901920410>
(Ringme/Телфин). Базовый URL: `https://apiproxy.telphin.ru/api/ver1.0/`. Обязателен
`Accept-Encoding: gzip`.

## Авторизация (trusted-приложение)

Приложение создаётся на `https://apiproxy.telphin.ru/app/register` (тип **trusted**, доступ **Call API**).

```
POST /oauth/token        (application/x-www-form-urlencoded)
grant_type=client_credentials&client_id=<App ID>&client_secret=<App Secret>
→ {"access_token": "...", "token_type": "Bearer", "expires_in": 3600, "scope": "all"}
```

Дальше `Authorization: Bearer <token>`. refresh_token у trusted нет — при 401 запросить токен заново.

`GET /user/` → `{"client_id": 48370, "login": "...", "timezone": "Europe/Moscow", ...}` — `client_id`
нужен в путях `/client/{client_id}/...`.

## Лимиты

`X-RateLimit-Limit/Remaining/Reset` в каждом ответе. На `/call_history/` наблюдалось 400 запросов/час,
на прочие ресурсы — 1000. Превышение → `429 rate_limit_exceeded` до конца часа. `/oauth`: 20 rps.

## История вызовов

```
GET /client/{client_id}/call_history/?start_datetime=YYYY-MM-DD HH:MM:SS&end_datetime=...&order=asc&page=1&per_page=500
GET /client/{client_id}/call_history/{call_uuid}?call_month=YYYY-MM
```

Интервал фильтрует `init_time_gmt`, всё время — UTC. Ответ: `{"page","per_page","order","call_history":[...]}`.

Поля звонка: `call_uuid`, `flow` (in/out), `result` (bridged — соединён с оператором; answered — отвечен,
но, возможно, только IVR/очередью; not answered; busy; rejected; failed), `init_time_gmt`,
`start_time_gmt`, `bridged_time_gmt`, `hangup_time_gmt`, `duration`, `bridged_duration`,
`extension_name` (`05262*099@sipproxy.telphin.ru`), `extension_type` (phone/ivr/queue),
`from_username`, `to_username`, `bridged_username`, `did_number`, `from_screen_name`,
`hangup_disposition`, `cdr[]`.

Ноги `cdr[]`: `flow` (in/out/transfer), `extension_name`, `result` (answered / not answered /
answered elsewhere …), `source_number`, `dest_number`, `ani_number` (линия исходящего),
`record_uuid`, `record_file_size`, `storage_url`, `transfer_reason`.

Типичные сценарии (реальные данные):

- исходящий: одна нога `out`, `result=answered`, запись в этой ноге, `ani_number` = номер линии;
- входящий через IVR → очередь: `in` (IVR 099) → `transfer` (dest 300) → `in` очереди 300 → по ноге на
  каждого агента (`answered elsewhere` / `not answered`, у ответившего `answered` + запись);
- входящий на MikoPBX: IVR → `transfer` dest `05262*600` → нога `in` добавочного 600.

## Записи разговоров

Файл — по `storage_url` из ноги (постоянная ссылка, без авторизации; MP3 8 кГц mono 16 kbps).
Если ссылки нет: `GET /client/{client_id}/record/{record_uuid}/storage_url/` → `{"record_url": "..."}`.
Альтернативы: `GET /client/{client_id}/record/{record_uuid}` (тело — файл),
`GET /client/{client_id}/record/?start_datetime&end_datetime` (список).

## Внутренние номера

`GET /client/{client_id}/extension/?per_page=1000` → `[{"id", "name": "05262*576", "type": "phone|ivr|queue", "label": "ФИО", ...}]`.
