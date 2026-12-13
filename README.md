# ISFA Members

WordPress plugin for the Israel Sport Fishing Association (isfa.org.il): member records, 12-month membership expiry and renewals, staff screens, and sync with ManyChat (WhatsApp).

## Status
Skeleton only (0.0.1). Phase 1 scope is in the spec document.

## Deployment
- Staging: Cloudways Git deployment pulls `main` into `public_html/wp-content/plugins/isfa-members`.
- Live: only after explicit approval for each release.

## Safety
- `ISFA_MEMBERS_SEND_ENABLED` (wp-config.php) must stay `false` on staging: no messages are sent to members.
- No member data, credentials or exports are ever committed to this repository.
