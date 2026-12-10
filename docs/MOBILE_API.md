# Mobile App API (v1)

> **ซิงค์กับเว็บล่าสุด:** 2026-11-03 — ถึงรายการ "แอปมือถือ (ระยะ 12)" ใน `docs/DEVELOPMENT_LOG.md` · ครั้งหน้าที่สั่ง "อัปเดตแอปตามเว็บ" ให้ไล่รายการในบันทึกการพัฒนาที่ใหม่กว่านี้

API สำหรับแอปมือถือ Pro Walker (Android / iOS) — แยกจากหน้าเว็บ (`routes/api.php`) ไม่เปลี่ยนการทำงานของเว็บ
ใช้ฐานข้อมูลและกฎสิทธิ์ชุดเดียวกับเว็บ

## การเข้าสู่ระบบ
- `POST /api/v1/auth/login` — `email`, `password`, `device_name` → `{ token, token_type, expires_at, user }`
  - เงื่อนไขเดียวกับเว็บ: บัญชีต้องมี `status = active`
  - กรอกรหัสผิด 5 ครั้ง (ต่ออีเมล + IP) → รอ 1 นาที (429)
  - บันทึกเข้า/ออกระบบ และรหัสผิด ลงประวัติการกระทำ (Activity Logs) เหมือนเว็บ
- ทุกคำขอหลังจากนั้นส่ง header `Authorization: Bearer <token>`
- token อยู่ได้ 30 วัน (`SANCTUM_TOKEN_EXPIRATION` เป็นนาที) — หมดอายุแล้วแอปต้องให้ล็อกอินใหม่
- `POST /api/v1/auth/logout` — ออกจากระบบเฉพาะเครื่องนี้
- บัญชีที่ถูกปิดหลังล็อกอิน → คำขอถัดไปได้ 401 และ token ถูกลบ

## ข้อมูลทั่วไป
| Method | Path | ใช้ทำอะไร |
|---|---|---|
| GET | `/api/v1/brand` | ชื่อ สี โลโก้ (ไม่ต้องล็อกอิน) |
| GET | `/api/v1/me` | ข้อมูลผู้ใช้, role, สิทธิ์ Labor (`labor.has_access`, `position`, `team_name`, `confined`) |
| PUT | `/api/v1/me/locale` | เปลี่ยนภาษา `th` / `en` / `my` / `zh` (บันทึกที่ `users.locale` เหมือนปุ่มเปลี่ยนภาษาบนเว็บ) |

ภาษาของข้อความตอบกลับ: ภาษาที่ผู้ใช้เลือกไว้ → header `Accept-Language` → ไทย

## เมนูของแอป
| Method | Path | ใช้ทำอะไร |
|---|---|---|
| GET | `/api/v1/menus` | เมนูที่บัญชีนี้ใช้ได้ (สิทธิ์ + การซ่อนเมนูของ Super Admin เหมือนแถบเมนูบนเว็บ) · บัญชี Labor ได้แค่ `labor` · เรียงและแบ่งหมวดเหมือนแถบเมนูเว็บ: `groups` (alerts / data / production / finance / system พร้อมชื่อหมวด) และแต่ละเมนูมี `group`, `title` (ชื่อเดียวกับเว็บ) · เมนูที่แอปยังไม่มีหน้าจอของตัวเองมี `web_path` → แอปเปิดหน้าเว็บนั้น · **ไม่มีเมนู Tickets ในแอป** (เจ้าของตัดสินใจ 2026-11-03 — API `/tickets` ถูกถอดออก) |
| POST | `/api/v1/menus/{key}/unlock` | ใส่รหัสผ่านเมนู (เมนูที่ Super Admin ตั้งรหัสไว้) — จำต่อเครื่อง 30 นาทีนับจากใช้งานล่าสุด เหมือนเว็บ · ผิด 5 ครั้งพักชั่วคราว |

เมนูที่ถูกซ่อน → 403 `{ menu_disabled: true }` · เมนูที่ต้องใส่รหัส → 403 `{ locked: true, menu_key }`

## โปรแกรมหลัก (อ่านอย่างเดียว) — บัญชี Labor เข้าไม่ได้ (403) เหมือนเว็บ
| Method | Path | สิทธิ์ / เมนู | ใช้ทำอะไร |
|---|---|---|---|
| GET | `/api/v1/dashboard` | `view-dashboard` · เมนู dashboard | ตัวเลขเดียวกับหน้า Dashboard |
| GET | `/api/v1/employees?search=&employer_id=&page=` | `view-employees` · เมนู employees | ค้นหาลูกจ้าง (ฟิลด์ค้นหาเดียวกับเว็บ) |
| GET | `/api/v1/employees/{id}` | + `EmployeePolicy::view` | รายละเอียด (หัวข้อเดียวกับหน้าพรีวิวบนเว็บ) + วันหมดอายุ + ลิงก์ไฟล์ |
| GET | `/api/v1/files/employees/{id}/{field}` | ลิงก์มีลายเซ็น อายุ 30 นาที | เปิดไฟล์เอกสารลูกจ้าง |
| GET | `/api/v1/employers?search=&page=` | `view-employers` · เมนู employers | ค้นหานายจ้าง |
| GET | `/api/v1/employers/{id}` | | รายละเอียดนายจ้าง (ไม่ส่งรหัสผ่านใด ๆ) |
| GET | `/api/v1/notifications/summary` | เมนู notifications | แท็บการแจ้งเตือน + จำนวน |
| GET | `/api/v1/notifications?type=&search=&page=` | | รายการแจ้งเตือน (ลำดับ/การกรองเดียวกับเว็บ) |

| GET | `/api/v1/workflow/tabs` | admin/staff/caretaker · เมนู workflow | แท็บประเภทงาน + จำนวนการ์ดงาน |
| GET | `/api/v1/workflow/orders?work_type_id=&search=&completed=1` | | การ์ดงาน + ความคืบหน้า |
| GET | `/api/v1/workflow/orders/{id}` | | ลูกจ้างในงาน + ขั้นตอน + ติ๊กแล้วขั้นไหน |
| POST | `/api/v1/workflow/items/{item}/step-toggle` | `update-progress-steps` | ติ๊ก/ยกเลิกติ๊กขั้นตอน — เรียก `WorkflowController::toggleStep` ของเว็บโดยตรง |
| GET | `/api/v1/tickets?status=&search=` | เมนู ticket_inbox (เจ้าหน้าที่) / employer_ticket (นายจ้าง) | ตั๋วงาน |
| GET | `/api/v1/tickets/{id}` | | ข้อความในตั๋ว (เปิดแล้วล้างจำนวนยังไม่อ่าน) |
| POST | `/api/v1/tickets/{id}/replies` | | ตอบกลับด้วยข้อความ (สถานะ/ยังไม่อ่าน เปลี่ยนแบบเดียวกับเว็บ) |
| GET | `/api/v1/agents`, `/importers`, `/delegates` | `view-agents` / `view-importers` / `view-delegates` | รายชื่อ (อ่านอย่างเดียว) |
| GET | `/api/v1/employees/{id}/edit` | `edit-employees` + เมนู `employees` | ฟอร์มแก้ไข: ช่องที่แก้ได้ + ค่าปัจจุบัน + `loaded_at` (เวลาที่เปิดฟอร์ม) · `show` ส่ง `can_edit` บอกว่าแสดงปุ่มแก้ไขได้ไหม |
| GET | `/api/v1/employees/{id}` (ส่วนเพิ่ม) | — | `header` (ชื่อ + ป้ายหมดอายุ 4 อย่างแบบหัวโปรไฟล์บนเว็บ: passport/visa/work_permit 30 วัน, 90 วัน 15 วัน) · `tabs` = 3 แท็บเหมือนเว็บ (`personal` / `passport` / `employment`) แต่ละแท็บมี `sections` · `sections` เดิมยังส่ง (รวมทุกแท็บ) ให้แอปรุ่นเก่า |
| GET | `/api/v1/employers/{id}` (ส่วนเพิ่ม) | — | `tabs` = `info` / `access` (อีเมล + RE Code — **ไม่ส่งรหัสผ่าน**) / `signers` · `documents` (เอกสารแนบนายจ้าง 6 ช่อง + วันหมดอายุ + ลิงก์เปิดไฟล์ชั่วคราว `files/employers/...`) · `addresses` มี `type_label`, `is_document_address` · ประวัติการจ้างงานของนายจ้าง: `GET /employment-history?employer_id=` |
| PUT | `/api/v1/employees/{id}` | `edit-employees` + เมนู `employees` | `{fields: {ช่อง: ค่า}, loaded_at}` ส่งเฉพาะช่องที่เปลี่ยน → บันทึกผ่าน `EmployeeController::update()` ของเว็บ (ตรวจข้อมูล, บันทึกประวัติ, ช่องที่คนอื่นแก้หลังเปิดฟอร์มจะคงค่าของเขา → `kept_notice`) · ช่องนอกรายการ (นายจ้าง, ไฟล์, รหัสผ่าน, อีเมล ฯลฯ) = 422 · สัญญาหมดอายุ = 423 |
| POST | `/api/v1/employees/{id}/documents` | `edit-employees` + เมนู `employees` | multipart: `field` (`employeePhoto` / `employee_doc_1`–`18`), `file` (jpg/png/pdf ≤ 10 MB), `description` (ชื่อเอกสารช่อง 9–18) → บันทึกผ่าน `EmployeeController::update()` ของเว็บ (เก็บไฟล์เดิมเข้าคลัง ไม่ลบ) · ฟอร์ม `/edit` ส่งรายการช่อง `documents` |
| GET | `/api/v1/employment-history` | `view-employees` + เมนู `employment_history` | ลูกจ้างที่ออกแล้ว (ใหม่สุดก่อน) + วันที่ออก + เหตุผล · ค้นหา / `ID:123` |
| GET | `/api/v1/incomplete-employees` | `manage-tickets` + เมนู `incomplete_data` | ลูกจ้างที่ยังกรอกช่องบังคับไม่ครบ (ช่องบังคับจาก Super Admin → `employee_mandatory_fields`) + ชื่อช่องที่ขาด · ไม่มีการตั้งค่า = รายการว่าง |
| GET | `/api/v1/groups?type=affiliated\|independent`, `/groups/{id}` | `view-employees` + เมนู `group_team` | กลุ่มและทีม + จำนวนสมาชิก · หน้ากลุ่ม = ทีม + ลูกจ้างในทีม · กลุ่มของนายจ้างที่มองไม่เห็น = 404 |
| GET | `/api/v1/activity-logs/days?month=Y-m`, `/activity-logs?date=Y-m-d` | admin / super-admin + เมนู `activity_logs` | จำนวนรายการต่อวัน · รายการของวัน (ค้นหา, `action`, `user_id` เหมือนหน้าเว็บ) พร้อมข้อความ, สิ่งที่เปลี่ยน, อุปกรณ์ |
| GET | `/api/v1/users?role=` | admin / super-admin + `manage-users` + เมนู `user_management` | รายชื่อผู้ใช้ตามบทบาท + จำนวนต่อแท็บ · Super Admin ซ่อนจาก Admin · **ไม่ส่งรหัสผ่าน** · แก้ไขผู้ใช้ทำบนเว็บ |

| GET | `/api/v1/finance/summary` | admin / super-admin · เมนู finance | รายรับวันนี้/เดือนนี้ (ตามวันที่รับเงิน), รอชำระ, เกินกำหนด — ไม่นับใบเสนอราคา |
| GET | `/api/v1/finance/transactions?status=outstanding\|pending\|partial\|paid\|overdue&search=` | | บิล |
| GET | `/api/v1/finance/transactions/{id}` | | รายละเอียดบิล + การรับชำระ + ลูกจ้างในบิล |

| GET | `/api/v1/resolutions/{registration\|renewal}/tabs` | admin/staff/caretaker · เมนู registration_resolution / renewal_resolution | แถบมติ + จำนวนลูกจ้าง |
| GET | `/api/v1/resolutions/{type}/tabs/{tab}` | | ตัวเลขสรุป (เหมือนหัวหน้าเว็บ), จำนวนตามขั้นตอนล่าสุด, นัดหมายใกล้ถึง |
| GET | `/api/v1/resolutions/{type}/tabs/{tab}/employers?search=&page=` | | นายจ้างในแถบ + ตัวเลขของแต่ละราย (ลำดับเดียวกับเว็บ) |
| GET | `/api/v1/resolutions/{type}/tabs/{tab}/employers/{id}?search=&show_cancelled=1` | | ลูกจ้างของนายจ้างในแถบ: ขั้นตอน, นัดหมาย, ชีวมิติ, ทีม, เลขคำขอ, หมายเหตุ |
| POST | `/api/v1/resolutions/{type}/tabs/{tab}/progress/{employee}` | `update-progress-steps` | ติ๊ก/ยกเลิกติ๊ก — เรียก `RegistrationController` / `RenewalController::updateProgress` ของเว็บโดยตรง |
| GET | `/api/v1/pre-production/tabs` | admin/staff/caretaker · เมนู production | แท็บประเภทงาน + จำนวนการ์ดที่อยู่ใน Pre-Production |
| GET | `/api/v1/pre-production/orders?work_type_id=&search=` | | การ์ดงานสถานะ pre_production |
| GET | `/api/v1/pre-production/orders/{id}` | | ลูกจ้าง + ขั้นตอนเตรียมงาน (stage = preparation) |
| POST | `/api/v1/pre-production/items/{item}/step-toggle` | `update-progress-steps` | ติ๊ก — `WorkflowController::toggleStep` ของเว็บ |
| GET | `/api/v1/sales/summary` | admin/super-admin/staff · เมนู sales | จำนวนในแต่ละคอลัมน์ |
| GET | `/api/v1/sales?status=quoted\|deciding\|confirmed\|history&search=` | | รายการลูกค้าในคอลัมน์ |
| GET | `/api/v1/sales/{id}` | | ลูกค้า + ใบเสนอราคา + การรับชำระ + ลูกจ้าง (ไม่ส่งรหัสผ่าน) |
| PUT | `/api/v1/sales/{id}/status` | | ย้ายการ์ด (quoted / deciding / confirmed เท่านั้น) — `SalesLeadController::updateStatus` ของเว็บ |

แถบต่ออายุรวมลูกจ้างที่ถูกดึงมาจากมติลงทะเบียน (`EmployeeRenewalLink`) โดยใช้สถานะของลิงก์ เหมือนเว็บ

ขอบเขตข้อมูลใช้ของเดิมของโมเดล: นายจ้างเห็นเฉพาะของตัวเอง, ผู้ดูแลลูกค้าเห็นเฉพาะนายจ้างที่ดูแล

## Pro Walker Labor
| Method | Path | ใช้ทำอะไร |
|---|---|---|
| GET | `/api/v1/labor/dashboard` | ตัวเลขเดียวกับหน้าแดชบอร์ด Labor บนเว็บ (ใช้โค้ดคำนวณชุดเดียวกัน) |

| GET | `/api/v1/labor/teams` | ทุกตำแหน่งยกเว้นลูกทีม (หัวหน้าทีมเห็นแค่ทีมตัวเอง) | รายชื่อทีม + ยอดคงค้าง |
| GET | `/api/v1/labor/teams/{id}` | เหมือนหน้าทีมบนเว็บ | สมาชิก, บิล 20 ใบล่าสุด, ลูกค้าของทีม, รายการบัญชี (ทีละ 30) |
| GET | `/api/v1/labor/bills?payment_status=outstanding\|paid&search=` | `manage-labor-ledger` | บิลเรียกเก็บ |
| GET | `/api/v1/labor/bills/{id}` | `manage-labor-ledger` | รายละเอียดบิล + การรับชำระ |

`mode` บอกว่าผู้ใช้เห็นอะไร (เหมือนเว็บ):
- `own-member-only` (ลูกทีม) → `own_member`
- `own-team-only` (หัวหน้าทีม) → `own_team`
- `overview` (บัญชี / แอดมิน / super-admin) → `teams`, `recent_activity`, `books_balance`, `charge_type_stats`
- `overview-plus-own-team` (ผู้ถือหุ้นที่มีทีมของตัวเอง) → overview + `own_team`

## การแจ้งเตือนบนมือถือ (Push)

| Method | Path | หมายเหตุ |
|---|---|---|
| POST | `/api/v1/push-tokens` | `{token: "ExponentPushToken[...]", platform: ios\|android}` · token ย้ายไปเป็นของคนที่ล็อกอินล่าสุดบนเครื่องนั้น · ใช้ได้ในโหมดอ่านอย่างเดียว |
| DELETE | `/api/v1/push-tokens` | `{token}` · ปิดการแจ้งเตือนของเครื่องนี้ (แอปเรียกก่อนออกจากระบบ) |

ส่งผ่าน Expo push service (`App\Services\ExpoPushService`, ไม่ต้องมีคีย์) · **แชท:** `ChatMessagePushObserver` (หลังตอบกลับแล้ว ไม่ทำให้การส่งข้อความช้า/ล้ม) → ผู้รับแชทส่วนตัว / สมาชิกกลุ่ม / Community เฉพาะคนที่ถูก @ · **สรุปเช้า:** `app:push-expiry-digest` 06:10 นับแบบเดียวกับ `GET /notifications/summary` ของแต่ละคน · `data.kind` = `chat` (`chat_id`, `chat_type`) หรือ `notifications` · ปิดทั้งระบบ: `PUSH_NOTIFICATIONS_ENABLED=false`

## แชท
endpoint เดียวกับแชทบนเว็บ (`ChatController`) — กฎสิทธิ์เดิมทั้งหมด (นายจ้าง/ผู้ไม่มีสิทธิ์ `use-chat` ได้ 403)
`GET /chat/contacts` · `GET /chat/messages/{id}` · `GET /chat/check-new` · `POST /chat/mark-as-read` · `POST /chat/send` · `POST /chat/upload` · `GET /chat/search-users` · `GET /chat/groups/{id}`
(ทั้งหมดขึ้นต้นด้วย `/api/v1`)

## โหมดดูอย่างเดียว (สัญญาหมดอายุ)
เหมือนเว็บ: คำขอที่เขียนข้อมูลได้ 423 `{ read_only: true, message }` — ดูข้อมูลและออกจากระบบยังทำได้

## ทดสอบ
`php artisan test tests/Feature/Api`
