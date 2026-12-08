# นโยบายด้านความปลอดภัย (Security Policy)

**StudentTest Web Portal** — [ภาษาไทย](#ภาษาไทย) | [English](#english)

---

## ภาษาไทย

### เวอร์ชันที่ได้รับการดูแลด้านความปลอดภัย

| เวอร์ชัน | สถานะการสนับสนุน |
| :--- | :--- |
| `2.2.x` (ล่าสุด) | รองรับและอัปเดตแพตช์ความปลอดภัย |
| `2.0.x – 2.1.x` | แนะนำให้อัปเกรดเป็น `2.2.x` |
| `< 2.0.0` | สิ้นสุดการสนับสนุน |

### วิธีรายงานช่องโหว่ด้านความปลอดภัยอย่างรับผิดชอบ

เนื่องจาก **StudentTest Web Portal** ถูกนำไปใช้งานจริงในสถานศึกษาและเกี่ยวข้องกับข้อมูลส่วนบุคคลของนักเรียน คะแนนสอบ และข้อสอบ **กรุณาอย่ารายงานช่องโหว่ด้านความปลอดภัยผ่าน GitHub Issues สาธารณะ**

หากพบช่องโหว่หรือข้อบกพร่องด้านความปลอดภัย กรุณารายงานเป็นการส่วนตัวผ่านช่องทาง:

- **GitHub Private Security Advisories:**  
  [รายงานช่องโหว่แบบส่วนตัว (New Security Advisory)](https://github.com/kuromineko/StudentTest-Webportal/security/advisories/new)

กรุณาระบุรายละเอียดต่อไปนี้เท่าที่ทำได้เพื่อให้ทีมตรวจสอบได้รวดเร็ว:

1. ประเภทของช่องโหว่และผลกระทบที่อาจเกิดขึ้น
2. เวอร์ชันของระบบ (`v2.2.x`), เวอร์ชัน PHP และ Web Server (Apache / Nginx / IIS)
3. ขั้นตอนการทำซ้ำ (Steps to Reproduce) หรือ Proof of Concept (ห้ามใช้ข้อมูลจริงของสถานศึกษาใด ๆ ในการทดสอบ)
4. ข้อเสนอแนะในการแก้ไข (ถ้ามี)

### ระยะเวลาการตอบกลับและแก้ไข

- **ยืนยันการรับรายงาน:** ภายใน **72 ชั่วโมง**
- **ประเมินความรุนแรงและวางแผนแก้ไข:** ภายใน **7 วันทำการ**
- **ออกแพตช์และประกาศเผยแพร่อย่างประสานงาน (Coordinated Disclosure):** เมื่อออกเวอร์ชันแก้ไขแล้ว จะให้เครดิตผู้รายงานตามความสมัครใจ

### ขอบเขตความปลอดภัยที่โครงการให้ความสำคัญ

- การโจมตีระดับฐานข้อมูลและเว็บมาตรฐาน (SQL Injection, XSS, CSRF, Session Fixation, Broken Access Control)
- การเข้าถึงข้ามบทบาท (Privilege Escalation ระหว่างสาธารณะ / นักเรียน / ครูผู้สอน / ฝ่ายวิชาการ)
- การรั่วไหลของคลังข้อสอบ เฉลย หรือภาพประกอบข้อสอบ (`data/exam_media/`, `teacher/media`)
- การเข้าถึงไฟล์ฐานข้อมูล ไฟล์สำรอง หรือสคริปต์ต้องห้าม (`data/*.sqlite`, `data/backups/`, `uploads/*.php`, `setup`)
- การเลี่ยงระบบป้องกัน Brute-Force, Rate Limiting หรือ Stealth 404
- ความปลอดภัยด้าน PDPA (การป้องกันไม่ให้จัดเก็บหรือเปิดเผยเลขบัตรประจำตัวประชาชนตัวจริง)
- การนำเข้าไฟล์ `.STDB` (ต้องตรวจสอบลายเซ็น `WebExportMeta` และปฏิเสธไฟล์ฐานข้อมูลหลักที่มีข้อมูลลับ)

### ข้อแนะนำด้านความปลอดภัยสำหรับผู้ดูแลระบบสถานศึกษา

1. **เปิดใช้งาน HTTPS (TLS/SSL)** เสมอ โดยเฉพาะเมื่อใช้กล้องมือถือ/Webcam ตรวจข้อสอบ OMR และตอนล็อกอิน
2. **ตั้งสิทธิ์โฟลเดอร์ให้เหมาะสม:** โฟลเดอร์ `data/`, `data/exam_media/`, `data/backups/` และ `uploads/` ควรให้เขียนได้เฉพาะ Web Server (`755`) และตรวจสอบว่าไฟล์ `.htaccess` ทำงาน (หรือตั้งกฎ Nginx ตามที่ระบุใน `README.md`)
3. **เปลี่ยนรหัสผ่านเริ่มต้นทันที** หลังติดตั้งและสร้างบัญชีครูผู้สอน โดยใช้รหัสผ่านที่คาดเดาได้ยาก
4. **ใช้ Cloudflare (Free Plan)** ครอบหน้าโดเมนโรงเรียนเพื่อช่วยกรองบอตสแกน URL และป้องกัน DDoS
5. **สำรองข้อมูลสม่ำเสมอ** ผ่านเมนู `สำรองและกู้คืนข้อมูล (Backup & Restore)` และเก็บไฟล์ `.ZIP` ไว้ในที่ปลอดภัยแบบจำกัดสิทธิ์

---

## English

### Supported Versions

| Version | Supported |
| :--- | :--- |
| `2.2.x` (Latest) | Supported with security updates |
| `2.0.x – 2.1.x` | Upgrade to `2.2.x` recommended |
| `< 2.0.0` | Not supported |

### Reporting a Vulnerability

Because **StudentTest Web Portal** is deployed in real schools handling student records, grades, and exam materials, **please DO NOT report security vulnerabilities through public GitHub Issues**.

Please report suspected vulnerabilities privately using:

- **GitHub Private Security Advisories:**  
  [https://github.com/kuromineko/StudentTest-Webportal/security/advisories/new](https://github.com/kuromineko/StudentTest-Webportal/security/advisories/new)

Please include as much of the following information as possible:

1. Type of vulnerability and potential impact
2. Affected version (e.g., `v2.2.1`), PHP version, and Web Server (Apache / Nginx / IIS)
3. Step-by-step reproduction instructions or Proof of Concept (never test against live school deployments without authorization)
4. Suggested mitigation or fix, if available

### Response Timeline

- **Initial acknowledgment:** Within **72 hours**
- **Triage and impact assessment:** Within **7 business days**
- **Patch & coordinated disclosure:** Once a fix is released, credit will be given to the reporter if desired

### Security Scope

Key areas of concern include:

- Standard web vulnerabilities (SQL Injection, XSS, CSRF, Session Fixation, Authentication/Authorization bypass)
- Cross-role privilege escalation (Public / Student / Teacher / School Admin)
- Unauthorized access to exam question banks, answer keys, or exam media (`data/exam_media/`, `teacher/media`)
- Direct exposure of SQLite databases, backups, config/internal files, or script execution in `uploads/`
- Bypass of login rate limiting, anti-enumeration controls, or Stealth 404 protections
- PDPA compliance issues (exposure or plaintext storage of national Citizen IDs)
- `.STDB` importer validation bypass (must strictly enforce `WebExportMeta` sanitized packages)

### Deployment Hardening Recommendations for Schools

1. Always serve the portal over **HTTPS (TLS/SSL)**.
2. Verify `.htaccess` rules are active on Apache (or apply the Nginx security block documented in `README.md`) so `data/`, `includes/`, and `.sqlite`/`.zip` files cannot be downloaded directly.
3. Enforce strong passwords for all School Admin and Teacher accounts.
4. Place the school domain behind **Cloudflare (Free Plan)** to mitigate automated URL scanners and traffic spikes on exam release days.
5. Perform regular full backups via **Backup & Restore** and store backup archives in encrypted, access-controlled storage.
