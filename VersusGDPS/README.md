# Damian GDPS Versus

GDPS-only fork of Tipp7's MIT-licensed Versus client. Original client copyright
2026 Tipp7; GDPS authentication, backend and integration by damian. The original
LICENSE and third-party notices are retained in source and binary resources.

Target: Geometry Dash 2.2091 and Geode 6. The interface and gameplay client are
based on upstream v1.1.1. This is a new beta backend, not Tipp7's private server.

The configured GDPS must be selected in GDPS Switcher. Sign in with your GDPS
account. Its login proof is exchanged for a temporary server-specific session.
There is no public-service fallback. Rooms, players, maps and Ranked data stay
in the chosen GDPS database. Bundled lobby geometry is used offline.

Backend: copy backend/*.php and backend/cosmetic-titles.json to your GDPS's versus2/ folder and apply schema.sql
with a database administrator. The normal application account needs only CRUD.
This backend requires the existing Damian GDPS account authentication and roles.
Keep existing config/connection.php; never distribute database credentials.

Development status and known gaps: development/STATUS.md.
Do not load the original tipp7.versus at the same time as this client.

The default backend is Damian's local server at http://192.168.0.143/gdps.
Devices must be on the same reachable LAN. Public download availability does not
make this LAN server reachable from the internet. Select this GDPS in Switcher;
http://gdps.local is an equivalent alias on Damian's configured Windows PC.
Use distinct GDPS accounts for opponents.

The owner cosmetic grant is stored in the local database, not shipped as a
universal unlock. It enables all customization categories and all 99 title IDs
without adding wins, matches, rating or permission to other GDPS accounts.
