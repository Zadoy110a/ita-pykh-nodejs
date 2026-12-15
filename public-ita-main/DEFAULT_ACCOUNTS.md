# Default Accounts & RBAC Setup (`db_public_ita`)

บัญชีผู้ใช้งานเริ่มต้นสำหรับระบบ **ITA Management System (Open Source)** ครบทั้ง 4 ระดับสิทธิ์ (เข้ารหัสรหัสผ่านด้วย `PASSWORD_BCRYPT`)

| Username | Password | Role (`role_id`) | คำอธิบาย |
| :--- | :--- | :--- | :--- |
| `admin` | `Admin@2026` | `super_admin` (1) | ผู้ดูแลระบบสูงสุด |
| `committee` | `Committee@2026` | `ita_committee` (2) | คณะกรรมการ ITA |
| `uploader` | `Uploader@2026` | `department_uploader` (3) | ผู้รับผิดชอบกลุ่มงาน |
| `auditor` | `Auditor@2026` | `auditor_viewer` (4) | ผู้ตรวจสอบ / ผู้บริหาร (อ่านอย่างเดียว) |

> **คำเตือนด้านความปลอดภัย:** กรุณาเปลี่ยนรหัสผ่านเริ่มต้นทั้งหมดทันทีก่อนนำระบบขึ้นใช้งานจริง (Production)

