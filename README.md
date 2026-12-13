# ISFA Members

WordPress plugin for the Israel Sport Fishing Association (isfa.org.il): member records, 12-month membership expiry and renewals, staff screens, and sync with ManyChat (WhatsApp).

## Status
0.1.0: member record (join date, expiry, status, member code), membership engine on paid orders
(12 months from the later of payment day and current expiry; undone on refund/cancel), daily status
refresh, settings screen for membership product IDs, WP-CLI `wp isfa backfill` (dry run by default,
`--apply` to write) and `wp isfa reset` (staging: removes all isfa_* fields).

Statuses: active (>30 days left), expiring (0-30), grace (1-30 days late), expired, prospect.

## Deployment
- Staging: Cloudways Git deployment pulls `main` into `public_html/wp-content/plugins/isfa-members`.
  `.github/workflows/deploy-staging.yml` runs the checks on every push to `main` and asks Cloudways to pull.
  It needs secrets `CLOUDWAYS_EMAIL`, `CLOUDWAYS_API_KEY` and variable `CLOUDWAYS_SERVER_ID`.
- Tests: `php tests/test-dates.php`.
- Live: only after explicit approval for each release.

## Safety
- `ISFA_MEMBERS_SEND_ENABLED` (wp-config.php) must stay `false` on staging: no messages are sent to members.
- No member data, credentials or exports are ever committed to this repository.
