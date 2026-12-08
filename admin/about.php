<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

render_admin_layout_start('เกี่ยวกับระบบและผู้พัฒนา (About)', 'about');
?>

<!-- ส่วนหัวเชิดชูโครงการและผู้พัฒนา -->
<div class="card" style="margin-bottom:22px; overflow:hidden;">
    <div style="background:linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 65%, var(--secondary) 100%); color:#fff; padding:30px 28px; border-bottom:4px solid var(--accent);">
        <div style="display:flex; align-items:center; gap:20px; flex-wrap:wrap;">
            <img src="../assets/img/app-icon.png" alt="StudentTest Icon" style="width:82px; height:82px; border-radius:18px; box-shadow:0 10px 24px rgba(0,0,0,0.28); flex-shrink:0;">
            <div style="flex:1; min-width:240px;">
                <div style="display:inline-flex; align-items:center; gap:6px; background:rgba(255,255,255,0.14); border:1px solid rgba(255,255,255,0.26); padding:4px 12px; border-radius:999px; font-size:12px; color:#FFE79A; font-weight:600; margin-bottom:8px;">
                    <?= svg_icon('verified', 14) ?> Open Source Software · MIT License · Version 2.2.1 (All-in-One)
                </div>
                <h2 style="margin:0 0 6px; font-size:24px; color:#fff;">StudentTest &amp; StudentTest Web Portal</h2>
                <p style="margin:0; font-size:14.5px; color:rgba(255,255,255,0.88);">
                    ระบบบริหารจัดการการสอบ ตรวจข้อสอบอัตโนมัติ (OMR) และเว็บไซต์ประกาศผลสอบออนไลน์มาตรฐานสถานศึกษา
                </p>
            </div>
        </div>
    </div>

    <div class="card-body" style="padding:26px 28px;">
        <h3 style="margin:0 0 12px; font-size:17px; color:var(--primary); display:flex; align-items:center; gap:8px;">
            <?= svg_icon('award', 20) ?> เจตนารมณ์ของผู้พัฒนา
        </h3>
        <div style="background:#FAFBFD; border:1px solid var(--border); border-left:4px solid var(--accent); border-radius:8px; padding:18px 20px; font-size:15px; line-height:1.8; color:var(--text);">
            <p style="margin:0 0 12px;">
                โครงการ <strong>StudentTest</strong> และ <strong>StudentTest Web Portal</strong> จัดทำขึ้นด้วยความมุ่งมั่นที่จะสนับสนุนงานวัดผลและประเมินผลทางการศึกษาของสถานศึกษาในประเทศไทย ให้สามารถเข้าถึงเครื่องมือจัดการข้อสอบ การตรวจกระดาษคำตอบอัตโนมัติ (OMR) และการประกาศผลสอบออนไลน์ที่มีมาตรฐาน ปลอดภัย และใช้งานได้จริง <strong>โดยไม่มีค่าใช้จ่ายใด ๆ ทั้งสิ้น</strong>
            </p>
            <p style="margin:0;">
                ผู้พัฒนาได้เผยแพร่ซอฟต์แวร์และซอร์สโค้ดทั้งหมดอย่างเปิดเผยในรูปแบบ <strong>Open Source</strong> ภายใต้สัญญาอนุญาต <strong>MIT License</strong> เพื่อให้สถานศึกษา ครูผู้สอน นักพัฒนา และผู้สนใจทุกท่านสามารถนำไปใช้งานได้อย่างเต็มรูปแบบ รวมถึงศึกษา ดัดแปลง ปรับปรุง และพัฒนาต่อยอดได้อย่างเสรี <strong>โดยไม่มีเงื่อนไขหรือข้อจำกัดใด ๆ</strong>
            </p>
        </div>

        <!-- หลักการสำคัญ 3 ประการ -->
        <div class="steps-grid" style="margin-top:22px;">
            <div class="step-card" style="padding:18px;">
                <div class="step-num" style="width:32px; height:32px; font-size:14px;">1</div>
                <h3>ใช้งานฟรีเต็มรูปแบบ</h3>
                <p>ไม่มีระบบล็อกฮาร์ดแวร์ (Hardlock) ไม่มีไฟล์ลิขสิทธิ์ และไม่จำกัดจำนวนสถานศึกษา ครู รายวิชา หรือนักเรียน</p>
            </div>
            <div class="step-card" style="padding:18px;">
                <div class="step-num" style="width:32px; height:32px; font-size:14px;">2</div>
                <h3>พัฒนาต่อยอดได้โดยไม่มีเงื่อนไข</h3>
                <p>เผยแพร่ภายใต้สัญญาอนุญาต MIT License อนุญาตให้ดัดแปลง ปรับแต่งให้เหมาะกับบริบทของโรงเรียน และต่อยอดได้อย่างอิสระ</p>
            </div>
            <div class="step-card" style="padding:18px;">
                <div class="step-num" style="width:32px; height:32px; font-size:14px;">3</div>
                <h3>มาตรฐานความปลอดภัย &amp; PDPA</h3>
                <p>แยกฐานข้อมูลหลักออกจากไฟล์สำหรับเว็บ เข้ารหัสข้อมูลส่วนบุคคลด้วย SHA-256 และมี QR Code ยืนยันความถูกต้องของเอกสาร</p>
            </div>
        </div>
    </div>
</div>

<!-- ข้อมูลผู้พัฒนาและแหล่งซอร์สโค้ด -->
<div class="form-grid-2" style="margin-bottom:22px;">
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('user', 18) ?> ข้อมูลผู้พัฒนา (Developer Credit)</h2>
        </div>
        <div class="card-body">
            <div class="audit-item" style="margin-bottom:12px;">
                <div class="audit-label"><?= svg_icon('award', 14) ?> ผู้พัฒนาหลัก (Lead Developer)</div>
                <div class="audit-val" style="font-size:17px; color:var(--primary);">kuromineko_dev</div>
            </div>
            <div class="audit-item" style="margin-bottom:12px;">
                <div class="audit-label"><?= svg_icon('shield', 14) ?> สัญญาอนุญาต (License)</div>
                <div class="audit-val">MIT License — Copyright &copy; 2026 kuromineko_dev</div>
            </div>
            <div class="audit-item" style="margin-bottom:0;">
                <div class="audit-label"><?= svg_icon('globe', 14) ?> โปรไฟล์ GitHub อย่างเป็นทางการ</div>
                <div class="audit-val">
                    <a href="https://github.com/kuromineko" target="_blank" rel="noopener noreferrer" style="color:var(--secondary); text-decoration:underline;">
                        https://github.com/kuromineko
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('database', 18) ?> ซอร์สโค้ดและระบบในโครงการ</h2>
        </div>
        <div class="card-body">
            <div class="audit-item" style="margin-bottom:12px;">
                <div class="audit-label"><?= svg_icon('clipboard', 14) ?> โปรแกรมเดสก์ท็อป (Windows WPF / OMR)</div>
                <div class="audit-val" style="font-size:13.5px;">
                    <a href="https://github.com/kuromineko/student-test" target="_blank" rel="noopener noreferrer" style="color:var(--secondary); text-decoration:underline;">
                        https://github.com/kuromineko/student-test
                    </a>
                </div>
            </div>
            <div class="audit-item" style="margin-bottom:12px;">
                <div class="audit-label"><?= svg_icon('globe', 14) ?> ระบบเว็บประกาศผลสอบ (PHP Web Portal)</div>
                <div class="audit-val" style="font-size:13.5px;">
                    <a href="https://github.com/kuromineko/StudentTest-Webportal" target="_blank" rel="noopener noreferrer" style="color:var(--secondary); text-decoration:underline;">
                        https://github.com/kuromineko/StudentTest-Webportal
                    </a>
                </div>
            </div>
            <div class="audit-item" style="margin-bottom:0;">
                <div class="audit-label"><?= svg_icon('info', 14) ?> สภาพแวดล้อมเซิร์ฟเวอร์ปัจจุบัน</div>
                <div class="audit-val" style="font-size:13px;">
                    PHP <?= e(PHP_VERSION) ?> · PDO SQLite <?= extension_loaded('pdo_sqlite') ? 'พร้อมใช้งาน' : 'ไม่พบ' ?> · ZipArchive <?= class_exists('ZipArchive') ? 'พร้อมใช้งาน' : 'ใช้ CSV' ?> · StudentTest Web Portal v2.2.1
                </div>
            </div>
        </div>
    </div>
</div>

<?php render_admin_layout_end(); ?>

