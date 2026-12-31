# Instructions for Claude

The user is probably not a developer. Use plain English, ask one thing at a time and do the technical work yourself.

## Files

- `web/` goes on the server: `tool/` (private tool), `draft/` (page a business sees), `assets/`
- `web/tool/config.example.php`: copy to `config.php`. All personal details live there and nowhere else.
- `web/tool/data/`: saved data, created while running. No database.
- `docs/privacy-section.md`: text for the privacy page

## First: the user's own repository

1. Copy the files without the Git history (`git clone --depth 1`, then remove `.git`), and run `git init`.
2. Create a new **private** repository in the user's own GitHub account and push there. Add no remote back to the source.
3. Check that `config.php` and `web/tool/data/` are ignored by Git before the first push.

## Setup

1. Ask for: business name, full name, address, email on their own domain, WhatsApp number, starting price, brand colour, cities. Do not make anything up.
2. No website yet? Build a simple home page and a privacy page first, in the user's own style.
3. Look at the server before uploading. If `tool`, `draft` or `assets` already exist there, upload into a new subfolder and set `BASE_URL` to match. Never overwrite or delete existing files.
4. Write `config.php` with a random `SETUP_CODE` (10+ characters).
5. Upload `web/` including the hidden `.htaccess` files. The user types the hosting password into the upload program or cPanel. It never goes into the chat or a file.
6. The user opens `BASE_URL/tool/`, enters the setup code and chooses a password. Do not do this for them.
7. Switch on SPF and DKIM in cPanel under "Email Deliverability". Add a DMARC record.
8. The user presses "Run setup check". Fix the cause of every red point and never bypass the check. Then "Send a test email to myself", and check that it is not in spam.
9. Empty `SETUP_CODE` and upload `config.php` again.
10. First test: "Add a business by hand" with the user's own business and a second mailbox of their own (`info@...`), then go through all steps.

Updates: upload changed files only. **Never overwrite or delete `tool/data/` on the server.** It holds the block list and the record of who was contacted.

## Making it their own

Everyone can see this repository, so the drafts should not stay as they are. Offer to give `web/draft/index.php` a look of its own: colours, motifs, wording. Cities and trades can be changed in `config.php` and at the top of `lib.php`. Many Nigerian businesses are not on the map, so adding them by hand matters.

## Fixed rules

- One email per business, read and sent by the user, at most 15 a day. No automatic or bulk sending, no follow-up emails to people who did not answer.
- First emails without consent only to shared company mailboxes. Personal and Gmail addresses need noted consent. Do not loosen `not_allowed()` in `mail.php`, and never note a consent that was not given.
- The rules were written for Nigeria. Other countries have other laws, and in Germany cold emails are generally not allowed. Do not add foreign cities without checking the law there first.
- Name, address, source, opt-out link and privacy link stay in every email.
- Only true statements. Never invent prices, hours, reviews or staff for a real business. The draft keeps the line "not the official website".
- Do not copy data about businesses or replies into the chat or into AI services. Totals are fine.
- Never ask for, read or store passwords.
- Keep the OpenStreetMap credit.
