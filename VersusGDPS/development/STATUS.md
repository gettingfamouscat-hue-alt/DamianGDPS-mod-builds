# GDPS Versus beta status

Windows v0.1.1 installed; user confirmed GDPS sign-in and Public Room open.
Mac Intel/Apple Silicon, Android32 and Android64 native builds passed.
Cross-device matches and full gameplay parity still need runtime testing.

Implemented: GDPS credential authentication, per-server identity boundary,
public/private 1v1 rooms, canonical GDPS-only maps and profiles, load barriers,
server verdicts, Ranked pairing/rating settlement, groups, match history and
account-scoped cosmetic grants. No fallback to Tipp7's public server.

Validation: isolated database fixtures for authorization, room/group lifecycle,
Ranked settlement/idempotency, cosmetic isolation and unchanged match stats;
1,500 verdict comparisons against the original MIT resolver; C++ URL boundary
checks; native builds for Windows, universal Mac, Android32 and Android64.

Known gaps: private upstream backend behavior cannot be reproduced exactly from
the public client. Auxiliary duels, replays, some admin, cosmetics achievement
progression and map-pool controls are unfinished and may return 501. No claim of
complete 1:1 backend parity or large-room load testing. The original client and
third-party licenses are retained. Cosmetic access is a server-side grant for
Damian's account; it does not fake Ranked scores or match history.

Current backend is hosted on Damian's LAN. Other devices need access to that LAN
or a separately deployed backend. Publishing the packages does not deploy the
server on Glowhost. Original tipp7.versus must be removed before using the fork.

## v0.1.2

Removed unlock popups and automatic title-notification polling. Ownership remains
available in the title picker. Fixed Standard Cup identifiers while retaining the
old classic alias and stored ratings. Added supported cup tier responses. Both
v0.1.1 and v0.1.2 wire versions stay accepted during rollout. The fork now uses
its own lifetime-marker key, avoiding collision with the original package.

Mac Demon Cup crash reported by user; opening Public Room alone did not validate
Ranked on Mac. The exact crash remains unconfirmed without a stack trace or a
retest after retiring the old Tipp7 package. Do not describe this patch as a
verified Mac crash fix.
