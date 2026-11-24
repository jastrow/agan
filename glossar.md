# Glossar

| Begriff | Bedeutung |
|---|---|
| Health-Endpoint | `GET /api/v1/health`. Öffentlicher Status-Check ohne JWT, inkl. DB-Verbindung. DB ok → HTTP `200`, `{"status":"ok","database":"ok"}`. DB nicht erreichbar → HTTP `503`, `{"status":"error","database":"error"}`. Quelle: `BACKLOG/E1-F1-techstack-setup.md`. |
