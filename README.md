# Local shop finder (Nigeria)

A small tool for web designers in Nigeria. It finds local businesses, checks their websites, prepares a website draft with their name, and writes them one personal email. You read every email and press Send yourself.

## Start

1. Open Claude Code in an empty folder.
2. Give it the link to this repository and write: **"Copy this into my own private repository and set it up for me."**
3. Claude reads `CLAUDE.md`, asks for your details and does the rest.

After that your copy is yours. It has no connection to this repository.

## What you need

- your own domain and web hosting with PHP 8.1 or newer (ordinary cPanel hosting is enough, no database)
- an email address on that domain, not Gmail
- a privacy page (text in `docs/privacy-section.md`)

## How it works

1. **Find:** search one of 18 Nigerian cities on OpenStreetMap, or add a business by hand, for example one from Instagram.
2. **Check:** the tool opens each website the way a phone does and notes clear problems.
3. **Write:** it shows the next business, the draft and the email. You read it, change it and send it. At most 15 a day, one email per business.
4. **Replies:** when a business leaves its WhatsApp number on the draft, you see it here and get an email.

## Who it writes to

Nigeria's data protection rules (NDPA 2023 and GAID 2025, article 18) ask for consent before direct marketing to people. In June 2026 the Federal High Court awarded damages to a man who got advertising he had not agreed to (Onimisi v GTCO). So the tool works like this:

- Shared company mailboxes that name no person, such as `info@` or `sales@` on a company domain: you may write a first email.
- Gmail, Yahoo and personal addresses: only after they agreed. The tool asks you to note how.
- Anyone who says no is blocked for good.

Writing to company mailboxes without consent follows one reading of the law, and no authority has confirmed it yet. This is not legal advice. Ask a Nigerian lawyer or the NDPC before you start.

## Licence

Code: MIT. Fonts: SIL Open Font License. Map data: © OpenStreetMap contributors, ODbL.
