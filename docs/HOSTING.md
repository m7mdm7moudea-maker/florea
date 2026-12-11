# الاستضافة والرفع — فلوريا

آخر تحديث: 2026-12-11. **الموقع شغّال على `https://florea.rafeeqbooks.com`** لحد ما يتشترى دومين خاص.
مفيش أي كلمة سر في الملف ده.

| البند | القيمة |
|---|---|
| الاستضافة | نفس حساب سمو ورفيق: IT Plus، باقة Business، حساب cPanel `rafeeq63`، السيرفر `server.host-in.net` (95.216.111.103) |
| الصب دومين | `florea.rafeeqbooks.com`، ومجلده `/home/rafeeq63/florea` (هو نفسه الريبو) |
| الكود | cPanel → Git Version Control، كلون من `https://github.com/m7mdm7moudea-maker/florea.git` (ببلك، فمش محتاج deploy key) على `main` |
| SSL | Let's Encrypt من AutoSSL، بيتجدد لوحده (الصب دومين كان مستبعد من AutoSSL، واتشال من الاستبعاد) |
| الحماية | `.htaccess` في الريبو: https بس، ومجلدات `docs` و`scripts` و`tests` و`.git` و`.claude` والملفات المخفية و`README.md` بترجّع 404/403 |
| نسخة احتياطية | `~/florea-setup-backup` و`~/florea-cpanel-htaccess.bak`: ملفات cPanel الافتراضية اللي اتشالت وقت الإعداد (موقع ثابت، مش محتاج PHP) |

## الرفع (كل تحديث)
1. `git push origin main` من الجهاز (GitHub Pages بيتحدث لوحده كمان).
2. cPanel → Git Version Control → `florea` → Manage → Pull or Deploy → **Update from Remote**.
   أو من API الجلسة: `VersionControl/update?repository_root=/home/rafeeq63/florea&branch=main`.
3. اتأكد: `curl -I https://florea.rafeeqbooks.com/` (200)، و`curl -I https://florea.rafeeqbooks.com/docs/HOSTING.md` (404).

## لما يتشترى دومين
اعمله addon domain على نفس المجلد، وغيّر `siteUrl` في `assets/js/config.js` والـ canonical/OG في `index.html`، وشغّل `node scripts/build-share-pages.mjs` و`node scripts/build-sitemap.mjs`، وارفع، وحوّل الصب دومين بـ 301.

ملاحظة: SSH من جهاز Mohamed الحالي مش شغال على الحساب ده (مفتاح `id_ed25519_itplus` مش موجود عليه)، فالإعداد كله اتعمل من cPanel.
