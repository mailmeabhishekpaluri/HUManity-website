# Conference RSVP

Public invitation URL: `https://humanityorg.foundation/conference-registration/`

This is an unlisted, link-only RSVP page, not an access-controlled invitation system. It is deliberately absent from website menus and the sitemap and has noindex directives in HTML and response headers. The logo returns to the homepage. Do not add incoming links from the public website.

The standalone page posts to `backend/api/conference/rsvp.php`. It uses the existing production `getDB()` connection. The conference table is created automatically using the same deployment convention as donation records; its definition is also in `backend/schema.sql`. No payment configuration is involved. The authenticated dashboard has a Conference RSVPs tab and CSV export.

Each response needs a name, organisation, email, mobile, city/district, attendance choice and invitation/contact confirmation. Role is optional. There is no identity-document collection, electronic signature or outbound email. One email may RSVP once per event. A successful response can be edited in the same page/session; otherwise guests contact HUManity with the reference. The page does not persist guest details in browser storage.

The endpoint validates fields, requires a session CSRF token, rejects foreign origins, bounds JSON request size, checks a honeypot and limits attempts per session. This is basic abuse protection, not invitation authentication; a forwarded link still opens. Registration closes after 10 January 2027, India time. Venue and timing are displayed on the page; detailed programme is shared by the organiser.

Run `php .hccf/conference-registration/test-records.php` with PDO SQLite for record validation, retry, edit, duplicate and Unicode tests. Syntax-check the two API files and `backend/admin.php`. Test the complete endpoint against a disposable database, never production credentials, and check both mobile and desktop form flows. Files under `.hccf/` are excluded from deployment.

## Confirmed guest update — 13 December 2026
The organiser confirmed attendance of all three guests in chat. Event: 10 January 2027, 9 a.m. until lunch, T-Works, Hyderabad. WhatsApp sharing is recipient-selected and never sends automatically. No referral identities or contacts are collected.

Profile/photo sources:
- Shruti Ojha role: https://www.telangana.gov.in/contacts/secretariat/ ; portrait: https://gadwal.telangana.gov.in/district-magistrate-profile/
- Anshu Gupta and Goonj logo: https://goonj.org/governing-body/
- Naghma Abidi role and portrait: https://www.isdm.org.in/our-people/naghma-abidi

Portraits replaced with the organiser-provided portrait-comparison.pdf images, extracted without re-encoding. Group image retained as an available asset; individual cards used for responsive display. Speaker labels and WhatsApp invitation copy follow organiser instructions. Badrinath's short career description is supported by https://alumni.kluniversity.in/events/event/296574.dz ; longer biography awaits organiser profile.
