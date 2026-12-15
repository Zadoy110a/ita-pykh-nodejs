# ITA Public Disclosure System — โรงพยาบาลพยัคฆภูมิพิสัย (Node.js)

ระบบเปิดเผยข้อมูลสาธารณะเพื่อความโปร่งใส (ITA / MOIT 1–22) แบบแยก **Frontend (Port 3000)** และ **Backend API (Port 4000)** ด้วย Node.js + Express

## โครงสร้างโปรเจกต์
- `backend/` — Node.js + Express REST API, RBAC 4 ระดับ, Mock JSON Database (`backend/data/live-db.json`), Multer File Upload และ Node.js Security WAF Guard
- `frontend/` — Express Proxy + Public ITA Portal (`/`), Staff Login (`/login`) และ Executive Admin Console (`/admin`)

## วิธีรันระบบ
```bash
# 1. รัน Backend (Port 4000)
cd backend
npm install
npm run dev

# 2. รัน Frontend (Port 3000)
cd frontend
npm install
npm run dev
```

## บัญชีทดสอบเริ่มต้น (RBAC 4 ระดับ)
| Username | Password | สิทธิ์ |
|---|---|---|
| `admin` | `Admin@2026` | ผู้ดูแลระบบสูงสุด (`super_admin`) |
| `committee` | `Committee@2026` | คณะกรรมการ ITA (`ita_committee`) |
| `uploader` | `Uploader@2026` | ผู้รับผิดชอบกลุ่มงาน (`department_uploader`) |
| `auditor` | `Auditor@2026` | ผู้ตรวจสอบ / ผู้บริหาร (`auditor_viewer`) |
