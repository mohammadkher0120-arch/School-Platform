# نَسَق — الواجهة الأمامية

React 19 + TypeScript + Vite. الدستور الملزم: `CLAUDE.md` (Obsidian & Copper). المصدر الوحيد للألوان والمقاسات: `src/styles/tokens.css`.

## التشغيل محلياً

```powershell
npm --prefix frontend install
npm --prefix frontend run dev
```

يمرّر Vite كل طلبات `/api` إلى الباك إند على `http://127.0.0.1:8000` (يغيَّر بالمتغير `NASAQ_API_TARGET`)، فتبقى الكوكيز من نفس الأصل ولا يلزم إعداد CORS.

## الفحوص

```powershell
npm --prefix frontend run typecheck
npm --prefix frontend test
npm --prefix frontend run check:palette
npm --prefix frontend run build
```

`/dev/ui-kit` معرض المكوّنات في وضع التطوير فقط، ولا يدخل في بناء الإنتاج.

## البنية

- `src/styles` — الرموز (tokens) والخطوط المستضافة محلياً.
- `src/lib` — عميل الـAPI (جلسة + XSRF)، رسائل الأخطاء العربية، التنسيق (التاريخ/الوقت/المال)، تحميل المزيد.
- `src/components/ui` — المكوّنات المشتركة الوحيدة (زر، حقل، جدول، نافذة، تنبيه…).
- `src/components/layout` — الهيكل الرئيسي، الشريط الجانبي، الشريط العلوي، تخطيط المصادقة.
- `src/features` — الشاشات: المصادقة، نظرة عامة، الإشعارات، الإعلانات، الطلاب، ملف الطالب.
- `frontend/brand/` — لوحات هوية قديمة (damson/teal) تجاوزها الدستور؛ لا تُستخدم كرموز.
