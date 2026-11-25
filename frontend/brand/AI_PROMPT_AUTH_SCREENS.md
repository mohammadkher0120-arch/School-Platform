# برومت شاشتي الدخول وإنشاء الحساب (نَسَق)

انسخ ما بين الخطين إلى نفس المحادثة التي ثبّتت فيها الهوية.

---

Using the Nasaq "Obsidian & Copper" identity you already adopted (same hex values, fonts, radii, Dot rule, logo, RTL rules), design the **authentication screens**: Login and Create Account. They are the first impression of the product, so they must look premium, calm, and unmistakably an education platform, while staying 100% inside the identity. Do not introduce new colors, fonts or a different logo.

## Layout (desktop 1440x900, RTL)
Full-height split screen, two halves, no outer margins, no card floating on a gradient:
- **Right half (form side, 50%)**: Paper `#F4F6F7` background. Content column 400px wide, vertically centered. Top: Nasaq logo tile + wordmark «نَسَق». Language switch (عربي / English) and light/dark toggle in the top corner as small quiet controls.
- **Left half (visual side, 50%)**: the brand panel described below.
- A thin 1px Mist divider between the halves is not needed; the contrast of the two surfaces is the divider.

## The visual side (most important)
Build a professional, editorial composition, not a stock-photo collage and not clip-art:
1. **Base**: obsidian `#202C32` surface with a very subtle obsidian-to-slate wash (`#202C32` to `#2B3D45`) and one faint thin copper line curving across the panel (1.5px, `#ECA47C` at 35% opacity), like a contour or ruled notebook line.
2. **Photograph**: a high-quality, realistic, documentary-style photo of a modern Arab classroom: a teacher in her 30s with a tablet beside a small group of students in school uniform, natural window light, shallow depth of field, authentic expressions (focused, not posed grins). Color-graded to the identity: slate-teal shadows, soft warm copper highlights, slightly desaturated, cinematic. Placed in a large rounded frame (18px radius) filling about 70% of the panel, bleeding to the bottom edge. No stock-photo clichés: no thumbs up, no raised hands in unison, no globe, no graduation caps, no cartoon people, no floating light bulbs or books.
3. **Product proof**: two small floating UI cards overlapping the photo edge, in the real product style (white cards, 18px radius, soft cool shadow): (a) a mini "today's attendance 96.0%" card with a slim slate progress bar and one copper dot, (b) a mini weekly timetable strip where today's day has the copper dot. These show it is a real teaching/administration platform. Arabic labels, tabular numbers.
4. **Headline** on the obsidian area above or below the photo, in Aref Ruqaa Bold, Paper color, 40px: «كل ما تحتاجه مدرستك، في نَسَق واحد». Under it one line in IBM Plex Sans Arabic, Mist color, 16px: «الحضور والجداول والنتائج والرسوم في مكان واحد، بلا ورق ولا تعقيد.»
5. Small footer line, Mist 60%: «مدرسة الأفق النموذجية · العام الدراسي 2026/2027».
6. Exactly ONE copper dot as accent on this panel (on the logo tile's noon, plus the timetable "today" dot). Do not add other copper fills.

## Screen 1: Login (تسجيل الدخول)
Form column content, top to bottom:
- Title (Aref Ruqaa Bold 32px, Obsidian): «أهلاً بعودتك»
- Subtitle (Plex 15px, Muted `#5B6E75`): «سجّل الدخول للمتابعة إلى لوحة المدرسة.»
- Field: label «البريد الإلكتروني», input with a leading mail icon, placeholder `name@school.edu`. LTR text inside the field.
- Field: label «كلمة المرور», input with a leading lock icon and a show/hide eye button at the end.
- A text link «نسيت كلمة المرور؟» aligned at the end of the row under the password field (slate teal link).
- Primary button, full width, 48px, obsidian `#202C32` fill, Paper text, radius 10px: «تسجيل الدخول». Hover: Slate 700. Loading state: the label replaced by a small spinner-free progress bar line inside the button and text «جارٍ الدخول».
- Below: a quiet line «ليس لديك حساب؟ <link>أنشئ حساباً</link>».
- Footer of the column: «بالدخول فإنك توافق على <link>سياسة الاستخدام</link>» in small Muted text.
- NO "remember me" checkbox, NO social login buttons (Google/Facebook), NO phone login. This is a school system with accounts created by the school.

### Login states to design (show as separate frames)
1. Default (empty).
2. Filled, ready.
3. Wrong credentials: an inline error banner above the button, 10px radius, Error `#B3263E` text on a light tint (`#FBE9EC`) with a small icon: «البريد الإلكتروني أو كلمة المرور غير صحيحة. تحقق منهما وأعد المحاولة.»
4. Too many attempts: banner in Warning `#8A5A00` on a light amber tint, with a live countdown: «محاولات كثيرة. حاول مرة أخرى بعد 00:48.» The button is disabled until the countdown ends.
5. Field validation: email field with error border and helper text «أدخل بريداً إلكترونياً صحيحاً».
6. Session expired: info banner in slate tint: «انتهت جلستك. سجّل الدخول من جديد.»

## Screen 2: Create account (إنشاء حساب)
Same split layout, same visual side (swap the headline to «ابدأ بإدارة مدرستك بوضوح» and keep the composition identical for continuity). Form column:
- Title: «إنشاء حساب», subtitle: «أدخل بياناتك لإرسال طلب حساب إلى إدارة المدرسة.»
- Field: «الاسم الكامل»
- Field: «البريد الإلكتروني»
- Field: «كلمة المرور» with a show/hide button and a **strength meter** under it (4 segments, slate fills progressively; weak=Error, medium=Warning, strong=Success) plus live rules list with check/dot icons: «12 حرفاً على الأقل», «يختلف عن بريدك الإلكتروني». (Minimum length is 12 characters.)
- Field: «تأكيد كلمة المرور» with a match indicator.
- Checkbox: «أوافق على <link>سياسة الاستخدام</link>».
- Primary button, full width: «إرسال طلب الحساب».
- Below: «لديك حساب؟ <link>سجّل الدخول</link>».
- IMPORTANT: there is NO role picker on this screen. The user cannot choose to be an admin, teacher or accountant; the school administrator assigns the role later.

### Create-account states to design
1. Default. 2. Password strength at weak/medium/strong. 3. Passwords don't match. 4. Email already used: «هذا البريد مسجّل مسبقاً. سجّل الدخول أو استعد كلمة المرور.» 5. **Success**: replace the form with a calm confirmation: a large slate check circle (no confetti), title «تم إرسال طلبك», text «ستصلك رسالة على بريدك عندما توافق إدارة المدرسة على الحساب.», secondary button «العودة لتسجيل الدخول».

## Responsive and dark mode
- **Mobile 390px**: the visual side collapses into a compact obsidian header band (about 180px) with the logo, the Ruqaa headline in 24px and a cropped strip of the photo behind a dark overlay; the form below on Paper, full-width fields, 48px controls. No floating cards on mobile.
- **Tablet 768px**: visual side becomes a 40% column.
- **Dark mode**: form side uses `#141C20`, fields on `#202C32`, hairlines `#2E3F47`, Paper text; the visual side stays obsidian and photo unchanged. Copper unchanged.

## Interaction details
Visible 2px slate focus rings, Tab order top to bottom, labels always visible (no placeholder-only labels), minimum 4.5:1 text contrast, error text announced with an icon (not color alone), Enter submits.

## Deliverables
For Login and Create Account: desktop light, desktop dark, mobile light. Plus the state frames listed above for Login and Create Account (light, desktop, form column only). Then list every copper usage so I can verify the Dot rule, and tell me if you had to deviate from the identity anywhere.

---

## ملاحظة تقنية (مهمة)
الباك اند الحالي **لا يدعم إنشاء حساب ذاتياً**: المستخدمون تنشئهم إدارة المدرسة (`POST /api/admin/users`)، والمتاح علناً هو الدخول واستعادة كلمة المرور فقط. لذلك صُمّمت شاشة «إنشاء حساب» كـ «طلب حساب» يصل للإدارة. لتشغيلها نحتاج لاحقاً endpoint جديداً (طلب حساب بانتظار موافقة المدير). الدخول و«نسيت كلمة المرور» جاهزان في الباك اند.
