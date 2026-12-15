# Telfin Cloud PBX integration for MikoPBX

Imports call history and call recordings from Telfin Cloud PBX (REST API, OAuth2 trusted app)
into MikoPBX CDR and serves them to 1C via `GET /pbxcore/telfin-pbx/cdr?offset=&limit=`.

Setup: create a **trusted** app with **Call API** access at <https://apiproxy.telphin.ru/app/register>,
enter App ID and App Secret in the module settings. Calls involving excluded numbers (default `600` —
the Telfin extension MikoPBX itself is connected through) are skipped.

See `readme.ru.md` and `docs/telfin-api.md` for details.
