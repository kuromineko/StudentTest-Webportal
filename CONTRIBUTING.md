# แนวทางการมีส่วนร่วมพัฒนาโครงการ (Contributing Guide)

**StudentTest Web Portal** — [ภาษาไทย](#ภาษาไทย) | [English](#english)

ขอบคุณที่สนใจร่วมพัฒนา **StudentTest Web Portal** โครงการนี้เผยแพร่ภายใต้สัญญาอนุญาต **MIT License** เพื่อสนับสนุนให้สถานศึกษา ครู และนักพัฒนาสามารถใช้งานและร่วมต่อยอดได้อย่างอิสระ

---

## ภาษาไทย

### 1. รูปแบบการมีส่วนร่วม

คุณสามารถช่วยพัฒนาโครงการได้หลายวิธี ได้แก่:

- **แจ้งข้อผิดพลาด (Bug Reports):** เปิด Issue พร้อมระบุเวอร์ชัน PHP, Web Server (Apache/Nginx/XAMPP), ขั้นตอนการเกิดปัญหา และภาพหน้าจอ (ต้องเซ็นเซอร์ข้อมูลจริงของนักเรียนและเลขบัตร ปชช. ก่อนแนบทุกครั้ง)
- **เสนอความสามารถใหม่ (Feature Requests):** อธิบายโจทย์การใช้งานจริงในโรงเรียน เพื่อให้ทีมและชุมชนร่วมออกแบบให้เหมาะสมกับสถานศึกษาไทย
- **ส่งโค้ดปรับปรุง (Pull Requests):** แก้ไขบั๊ก ปรับปรุงประสิทธิภาพ เพิ่มความแม่นยำระบบตรวจ OMR หรือพัฒนาฟีเจอร์ใหม่
- **ปรับปรุงเอกสารและคู่มือ:** แก้ไขคำอธิบายใน `README.md` หรือคู่มือในหน้า `guide.php`

### 2. การเตรียมสภาพแวดล้อมพัฒนา (Local Setup)

โครงการนี้ออกแบบให้เป็น **Zero-Dependency PHP + SQLite** ไม่ต้องติดตั้ง Composer, Node.js หรือ MySQL:

1. Fork และ Clone คลังซอร์สโค้ด:
   ```bash
   git clone https://github.com/<your-username>/StudentTest-Webportal.git
   cd StudentTest-Webportal
   ```
2. ตรวจสอบสภาพแวดล้อมที่รองรับ:
   - **PHP 7.4 – 8.5** พร้อม Extension `pdo_sqlite` และ `zip`
   - Web Server เช่น **Apache (XAMPP / Laragon / cPanel)** หรือ **Nginx** (เพื่อทดสอบ `.htaccess` และ Clean URLs)
3. วางโฟลเดอร์ไว้ใต้ Document Root (เช่น `C:\xampp\htdocs\WEB`) แล้วเปิดผ่านเบราว์เซอร์เพื่อตั้งค่าเริ่มต้น (`setup`) ด้วยข้อมูลสมมติเท่านั้น

### 3. มาตรฐานการเขียนโค้ดและข้อกำหนดสำคัญ

ก่อนเปิด Pull Request กรุณาตรวจสอบให้ครบทุกข้อต่อไปนี้:

- **รักษาแนวคิด Zero-Dependency:** ห้ามเพิ่มไลบรารีที่บังคับรัน Composer หรือ npm Build สำหรับการใช้งานจริงบน Shared Hosting
- **Clean URLs ไร้ `.php`:** ใช้ `portal_url(...)` สำหรับลิงก์ภายในหรือ URL ใน JavaScript (`fetch`, `form.action`, `location.href`) เพื่อให้ซ่อนนามสกุล `.php` ได้สมบูรณ์
- **ความปลอดภัยและ PDPA:**
  - ใช้ PDO **Prepared Statements** ทุกคำสั่ง SQL (ห้ามต่อสตริงตัวแปรลงใน SQL โดยตรง)
  - ตรวจ `verify_csrf()` ทุกฟอร์ม `POST` และ JSON API และใช้ `e(...)` ทุกจุดที่แสดงผล HTML
  - ห้ามจัดเก็บเลขบัตรประจำตัวประชาชนตัวจริงในฐานข้อมูล (เก็บเฉพาะค่าแฮช SHA-256 เท่านั้น)
  - รักษากลไก Stealth 404, Rate Limiting และสิทธิ์การเข้าถึงแยกตามบทบาท (`require_admin`, `require_teacher`, `require_student`)
- **ความเข้ากันได้ของกระดาษคำตอบ OMR (100% Desktop Parity):**
  - ห้ามเปลี่ยนพิกัดมาตรฐาน `794×1123` (กรอบ 3 ส่วน, แถบดำ 55 ขีด, คอลัมน์คำตอบ 1–4) ใน `includes/omr_sheet.php` และ `assets/js/omr_engine.js` โดยไม่ปรับให้ตรงกับฝั่ง [StudentTest Desktop](https://github.com/kuromineko/student-test) พร้อมกัน
- **มาตรฐานเอกสารพิมพ์ทางการ (A4):**
  - หัวกระดาษราชการ A4 ใช้ฟอนต์ `TH SarabunPSK` แสดงเฉพาะ **ตราประจำสถานศึกษาและชื่อโรงเรียน** ให้สะอาดเป็นทางการ
  - ใช้ไอคอน SVG ในตัว (`svg_icon(...)`) แทนการใช้ Emoji และห้ามอ้างอิงชื่อซอฟต์แวร์เชิงพาณิชย์ของบุคคลที่สาม
- **ห้าม Commit ข้อมูลจริงหรือไฟล์ชั่วคราว:** ตรวจสอบว่าไม่มีไฟล์ `data/*.sqlite`, `uploads/*`, `data/exam_media/*` หรือ `data/backups/*` หลุดเข้ามาใน Commit

### 4. ขั้นตอนการส่ง Pull Request

1. สร้าง Branch ใหม่จาก `main`:
   ```bash
   git checkout -b fix/short-description
   # หรือ
   git checkout -b feat/short-description
   ```
2. ใช้รูปแบบข้อความ Commit ที่อ่านง่าย (Conventional Commits):
   - `feat:` เพิ่มความสามารถใหม่
   - `fix:` แก้ไขข้อผิดพลาด
   - `security:` ปรับปรุงความปลอดภัย
   - `docs:` ปรับปรุงเอกสารหรือภาพหน้าจอ
   - `refactor:` ปรับโครงสร้างโค้ดโดยไม่เปลี่ยนพฤติกรรม
3. ทดสอบการทำงานจริงทุกบทบาทที่เกี่ยวข้อง (ฝ่ายวิชาการ / ครูผู้สอน / นักเรียน) รวมถึงการแสดงผล Clean URL และหน้าพิมพ์ A4
4. เปิด Pull Request มายัง Branch `main` พร้อมสรุปรายละเอียดการเปลี่ยนแปลงและวิธีทดสอบ

### 5. สัญญาอนุญาตของการมีส่วนร่วม

การส่ง Pull Request เข้าสู่โครงการนี้ถือว่าคุณยินยอมให้ผลงานที่ส่งร่วมเผยแพร่ภายใต้สัญญาอนุญาต **[MIT License](LICENSE)** เช่นเดียวกับโครงการหลัก และปฏิบัติตาม **[หลักปฏิบัติของชุมชน (Code of Conduct)](CODE_OF_CONDUCT.md)**

---

## English

Thank you for your interest in contributing to **StudentTest Web Portal**. This project is released under the **MIT License** to empower schools, teachers, and developers to use and extend the platform freely.

### 1. Ways to Contribute

- **Bug Reports:** Open an Issue with your PHP version, Web Server (Apache/Nginx/XAMPP), clear reproduction steps, and screenshots (always redact real student data and national IDs before attaching).
- **Feature Requests:** Describe the real school workflow problem you want to solve so maintainers and the community can design a clean solution.
- **Pull Requests:** Fix bugs, improve browser OMR accuracy, strengthen security, or build new features.
- **Documentation:** Improve `README.md`, inline guides (`guide.php`), or localization.

### 2. Local Development Setup

This project follows a **Zero-Dependency PHP + SQLite** design (no Composer, Node.js, or MySQL required):

1. Fork and clone the repository:
   ```bash
   git clone https://github.com/<your-username>/StudentTest-Webportal.git
   cd StudentTest-Webportal
   ```
2. Requirements:
   - **PHP 7.4 – 8.5** with `pdo_sqlite` and `zip` extensions enabled
   - **Apache** (XAMPP / Laragon / cPanel) or **Nginx** to test `.htaccess` Clean URL rules
3. Place the repository inside your web root (e.g., `htdocs/WEB`) and open it in a browser to complete initial setup using dummy test data.

### 3. Coding Standards & Checklist

Please verify every item below before opening a Pull Request:

- **Zero-Dependency Compatibility:** Do not introduce runtime dependencies requiring Composer, npm, or external database servers on Shared Hosting.
- **Clean URLs (No `.php` Exposure):** Use `portal_url(...)` for dynamic URLs in JavaScript (`fetch`, `form.action`, redirects) so `.php` extensions remain hidden.
- **Security & PDPA:**
  - Always use PDO **Prepared Statements** for SQL queries.
  - Enforce `verify_csrf()` on all `POST` handlers and JSON APIs, and escape HTML output with `e(...)`.
  - Never store raw national Citizen IDs (salted SHA-256 hashes only).
  - Preserve Stealth 404, login rate limiting, and role checks (`require_admin`, `require_teacher`, `require_student`).
- **OMR 100% Desktop Parity (`794×1123`):**
  - Keep answer sheet SVG coordinates (`includes/omr_sheet.php`) and browser CV coordinates (`assets/js/omr_engine.js`) strictly synchronized with [StudentTest Desktop](https://github.com/kuromineko/student-test).
- **Clean Official A4 Documents & UI:**
  - Use `TH SarabunPSK` for A4 printouts with clean headers (School Emblem + School Name only).
  - Use built-in inline SVG icons (`svg_icon(...)`), avoid emojis in UI/code, and avoid third-party commercial software names.
- **No Sensitive Runtime Files:** Never commit `data/*.sqlite`, `uploads/*`, `data/exam_media/*`, or `data/backups/*`.

### 4. Pull Request Workflow

1. Branch from `main`:
   ```bash
   git checkout -b fix/your-fix-name
   # or
   git checkout -b feat/your-feature-name
   ```
2. Follow Conventional Commits (`feat:`, `fix:`, `security:`, `docs:`, `refactor:`).
3. Test all affected roles (Admin / Teacher / Student), Clean URLs, and A4 print layouts locally.
4. Open a Pull Request targeting `main` with a clear summary and test verification notes.

### 5. License & Conduct

By contributing, you agree that your contributions will be licensed under the **[MIT License](LICENSE)** and that you will abide by our **[Code of Conduct](CODE_OF_CONDUCT.md)**.
