# نواقص الـ API (API gaps)

قائمة بما يحتاجه الموبايل من الـ backend وما زال ناقصاً أو غير متوافق.
حدّث هذا الملف عند إصلاح أي بند، وفعّل الـ flag المرتبط في الكود إن وُجد.

آخر مراجعة من الموبايل: 2026-11-25 · host: `https://booke.ly/api/v1`
آخر تصحيح حالة الإشعارات (Backend): 2026-11-25 — Firebase + `push-test` ✅ و SMTP + اختبار بريد ✅؛ المتبقي كود expiry (+ اختياري PROMO / تحقق recipient_email)

---

## مفتوحة (Open)

### 1. eSIM — عدّاد الباقات لكل دولة/قارة
| | |
|---|---|
| **Endpoint** | Agency `GET /esim/countries` (ليس مسار CPBooke) |
| **المشكلة** | أحياناً لا يُرسل `package_count` (أو ما يعادله) |
| **ما يحتاجه الموبايل** | حقل عدّ ثابت في الـ payload حتى لا تختفي الأرقام في الـ UI |
| **Workaround** | الواجهة تُظهر العنصر بدون عدّ (`esim_country_regions.dart`) |

---

### 2. إشعارات — بند كود واحد متبقٍ (التشغيل Push/Email مؤكَّد)

> **تصحيح 2026-11-25:** معظم ما كان يُوصف سابقاً كـ «نواقص كود» (pipeline، أحداث MVP، FCM channel، Inbox/Devices/Preferences، `push-test`، Scheduler تذكيرات، SMS OTP، واتساب اختياري) **موجود في الباكند**. Firebase و SMTP مؤكَّدان على السيرفر. Checklist §14 في [`notifications-backend-spec.md`](notifications-backend-spec.md) (alias: [`backend-notifications-spec.md`](backend-notifications-spec.md)) **قديم جزئياً** في بنود التشغيل.

#### جاهز (كود + تشغيل مؤكَّد — لا تُدرجه كنقص منتج)
Inbox / Preferences / Devices / `push-test` · Pipeline (Inbox دائماً → Push → Email حسب التفضيلات) · FCM `cpbooke_default` · **Firebase + `push-test` ✅ (2026-11-25)** · **SMTP + اختبار بريد ✅ (2026-11-25)** · أحداث MVP (دفع، فشل دفع، تذكرة، فندق، تأمين، login…) · Scheduler تذكيرات رحلة/فندق · طلبات دفع + حسابات مرتبطة (جزئياً بأسماء قوالب قد تختلف) · SMS OTP · واتساب (كود موجود، تفعيل اختياري)

#### ناقص فعلاً

| البند | النوع | ملاحظات |
|--------|--------|---------|
| **`PAYMENT_REQUEST_EXPIRY_REMINDER`** + تحويل الطلب لـ `expired` | كود ناقص | البند الوحيد المطلوب كعمل باكند إن رغبتم بكود الآن |
| **`PROMO_OFFER`** | كود اختياري غير مفعّل | ليس حاجزاً للـ MVP |
| Email لـ `recipient_email` في طلبات الدفع | تحقق على staging | تأكيد سلوك المسار على البيئة (SMTP جاهز؛ يبقى التحقق من مسار الطلبات) |

#### ترتيب العمل الآن
1. إن أردتم كوداً: `PAYMENT_REQUEST_EXPIRY_REMINDER` + تحديث status → `expired`

| | |
|---|---|
| **ما لا يفعله الموبايل** | لا يمرّر توكن واتساب ولا مفتاح SMTP — يسجّل الجهاز عبر `POST /notifications/devices` فقط |
| **Workaround عند فشل القنوات** | Inbox يُكتب حتى لو فشل Push/Email؛ المستخدم يرى الإشعار داخل التطبيق |

---

## مغلقة / متوافقة نسبياً (Notes)

- **`GET /saved-passengers/{id}/passport-image`** — مفعَّل (2026-11-25): يعيد بايتات الصورة (`image/jpeg|png|webp`) مع `auth:sanctum` + ملكية الراكب؛ بدون صورة → 404. `POST`/`DELETE` كما هما.
- **Firebase + `push-test`** — مؤكَّد على السيرفر (2026-11-25): credentials مضبوطة و`POST /notifications/push-test` ينجح.
- **SMTP + اختبار بريد** — مؤكَّد (2026-11-25): إرسال OTP/معاملات يعمل على البيئة.
- **Favorites `type=insurance`** — مقبول على `GET/POST/DELETE /favorites` و `GET /favorites/check`. العلم `FavoritesRepository.insuranceFavoritesSupportedByApi = true`.
- **Favorites `type=esim`** — الـ enum يقبله مع `snapshot` حر. واجهة المفضلة في الموبايل لم تُفعَّل بعد.
- **AI `mode=voice_action`** — `POST /ai/travel-assistant` لم يعد يرد 422. الرد الناجح يطابق `VoiceActionResponseValidator` (`intent`: `new_search` | `result_action` | `clarify`، و`action.type` بدون `pay` / `confirm_booking`). إذا Gemini غير متاح يرجع الشكل الصحيح `intent: unknown` + `fallback: true` حتى يكمّل Rules parser **بدون** تعطيل الوضع.
- **Shared flight** — `POST /api/v1/shared-flight` و `GET /api/v1/shared-flight/{token}` على booke.ly. التطبيق يجرب هذا المسار أولاً، ثم agency، ثم رابط legacy. `share_token` / `share_url` / `search` / `selected_offer` / `expires_at`.
- **Nearby airports** — `GET /api/v1/airports/nearby?lat=&lng=&radius_km=40` (يتطلب تسجيل دخول مثل باقي `/airports`). `data.airports[]` فيها `distance_km` و`latitude_deg`. إن لم يوجد مطار داخل النطاق: `data.source=featured`. `BooknowReferenceApiService.searchNearbyAirports` يستدعي هذا المسار. مرجع الـ agency ما زال يرجع قائمة فارغة لأن GPS ليس على host الوكالة.
- Soft errors (`422` validation, offline, timeout, 401, 404) **لا** تفتح dialog عام من `ApiErrorInterceptor` — الشاشات تتعامل معها محلياً عند الحاجة.
- Airline logos `/airlines` — 404 متوقع على بعض النشرات؛ مكبوت من الـ dialog العام.
- Hotel search/details و flight multi-provider results — أخطاء المزود تُعرض inline وليس dialog عام.

---

## قالب بند جديد

```markdown
### N. عنوان قصير
| | |
|---|---|
| **Endpoint** | `METHOD /path` |
| **المشكلة** | … |
| **ما يحتاجه الموبايل** | … |
| **Workaround** | … / لا يوجد |
| **Evidence** | تاريخ + status code + مقتطف JSON إن وُجد |
```
