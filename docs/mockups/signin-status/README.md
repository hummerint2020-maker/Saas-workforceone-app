# Sign In status line (3.31.193)

Approved by the owner on 2026-12-13. A line under the Sign In / Sign Out buttons says what a press is doing:

| When | Arabic | English |
|---|---|---|
| Any press, while it is sent | جارٍ تسجيل الحضور… / جارٍ تسجيل الانصراف… | Recording your Sign In… / Recording your Sign Out… |
| Offline mode checks the connection (up to 3 s) | جارٍ التحقق من الاتصال… | Checking the connection… |
| Offline mode sends the presses kept on the phone first (up to 10 s) | جارٍ إرسال الحضور المحفوظ على هذا الهاتف أولًا… | Sending the presses saved on this phone first… |
| Still waiting after 8 s (amber) | الاتصال بطيء، ما زلنا نحاول. لا تغلق التطبيق. | The connection is slow. Still trying, please don't close the app. |

The screenshots in this folder were taken on the real Sign In page, with the line added in the page.
- At 25 s the 3.31.192 message replaces the line, and the button works again.
- A press with no network is kept on the phone, and offline mode's own message says so.
