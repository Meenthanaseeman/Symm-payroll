# ขึ้นเว็บอัตโนมัติ (GitHub → alwaysdata)

ทำครั้งเดียว จากนั้นแก้โค้ดแล้วกด Commit เว็บจะอัปเดตเองภายใน 1–2 นาที

## ตั้งค่าครั้งแรก (~10 นาที)

### 1. สมัคร alwaysdata

1. สมัครที่ alwaysdata.com เลือกแพ็กเกจ **Free** (ไม่ต้องใช้บัตร)
2. ชื่อ account ที่ตั้งตอนสมัครจะเป็นชื่อเว็บ เช่นตั้ง `meenpayroll` เว็บจะเป็น `https://meenpayroll.alwaysdata.net`

### 2. สร้างฐานข้อมูล

1. เข้า admin.alwaysdata.com → **Databases → MySQL**
2. กด **Add a database** แล้วตั้งชื่อ `[account]_payroll` เช่น `meenpayroll_payroll`
3. ไปแท็บ **Users** → แก้ user ที่ชื่อเดียวกับ account
   - ตั้งรหัสผ่าน (จดไว้ ใช้เป็น `DB_PASSWORD`)
   - ติ๊กสิทธิ์ให้เข้าฐาน `_payroll` ได้

### 3. ตั้งรหัส FTP

1. ไปที่ **Remote access → FTP**
2. แก้ user ที่ชื่อเดียวกับ account แล้วตั้งรหัสผ่าน (จดไว้ ใช้เป็น `FTP_PASSWORD`)

### 4. ตั้งเวอร์ชัน PHP (ถ้าจำเป็น)

1. เข้า **Web → Sites** → แก้ไซต์หลัก
2. ดูว่า Root directory เป็น `/www/`
3. ดูว่า PHP เป็นเวอร์ชัน **8.x**

### 5. ใส่ Secrets ใน GitHub

1. เข้า repo บน GitHub → **Settings → Secrets and variables → Actions**
2. กด **New repository secret** แล้วเพิ่มทีละตัว:

| Name | ใส่อะไร |
|---|---|
| `ALWAYSDATA_ACCOUNT` | ชื่อ account เช่น `meenpayroll` |
| `FTP_PASSWORD` | รหัส FTP จากข้อ 3 |
| `DB_PASSWORD` | รหัสฐานข้อมูลจากข้อ 2 |

ถ้าตั้งชื่อฐานข้อมูลหรือ user ไม่ตรงแบบข้างบน ให้เพิ่ม `DB_NAME` / `DB_USER` / `FTP_USER` ด้วย

### 6. สั่ง deploy ครั้งแรก

1. ไปแท็บ **Actions → Deploy → Run workflow**
2. รอขึ้นเครื่องหมายถูกสีเขียว
3. เปิด `https://[account].alwaysdata.net/install.php` → ติดตั้ง (จะใส่ข้อมูลตัวอย่างหรือไม่ก็ได้)
4. เข้าระบบแล้ว **เปลี่ยน PIN แอดมิน** ทันที เพราะ PIN ตัวอย่างอยู่ใน README

---

## แก้โค้ดจากเครื่องไหนก็ได้

**แก้ในเบราว์เซอร์ (ไม่ต้องลงอะไร):**
1. เปิดหน้า repo แล้วกดปุ่ม **`.`** บนคีย์บอร์ด จะเปิด VS Code บนเว็บ (github.dev)
2. แก้ไฟล์ แล้วไปที่แท็บ Source Control → พิมพ์ข้อความ → **Commit & Push**
3. ระบบจะตรวจ syntax PHP แล้วอัปขึ้นเว็บเอง ถ้าโค้ดพัง ระบบจะไม่อัป และขึ้นกากบาทแดงในแท็บ Actions

**แก้บนคอมที่มี XAMPP:**
1. ใช้ GitHub Desktop → Clone repo ไปไว้ใน `htdocs\payroll`
2. เปิด `http://localhost/payroll/install.php` ได้เลย (config ค่าเริ่มต้นตรงกับ XAMPP)
3. แก้เสร็จกด Commit → Push

## หมายเหตุ

- ไฟล์ `config.server.php` (รหัสฐานข้อมูล) ระบบ deploy สร้างบนเว็บเอง ไม่อยู่ใน repo
- รูปบิลใน `uploads/` บนเว็บจะไม่ถูกลบตอน deploy
- alwaysdata สำรองข้อมูลให้อัตโนมัติ 3 วันย้อนหลัง
- แพ็กเกจฟรีของ alwaysdata ตั้งไว้สำหรับใช้ส่วนตัว/ทดลอง ถ้าบริษัทใช้จริงควรขึ้นแพ็กเกจเสียเงิน
