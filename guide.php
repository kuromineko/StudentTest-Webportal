<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_portal_installed();

$s = get_settings();
$condCfg = conduct_config();
$saDeptName = $condCfg['dept_name'];
$role = strtolower(trim((string)($_GET['role'] ?? '')));
if (!in_array($role, ['admin', 'teacher', 'student'], true)) {
    // เลือกแท็บเริ่มต้นตามบทบาทที่ล็อกอินอยู่ (ถ้าไม่ได้ล็อกอินให้เปิดฝ่ายวิชาการเป็นแท็บแรก)
    if (is_student_logged_in()) {
        $role = 'student';
    } elseif (is_teacher_logged_in()) {
        $role = 'teacher';
    } else {
        $role = 'admin';
    }
}

render_head('คู่มือการใช้งานระบบ (ฝ่ายวิชาการ · ครูผู้สอน · นักเรียน)', '');
?>
<body>
<?php render_public_navbar('guide'); ?>

<style>
.guide-tabs {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    margin-bottom: 24px;
}
.guide-tab-btn {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 18px;
    background: #FFFFFF;
    border: 2px solid var(--border);
    border-radius: var(--radius);
    cursor: pointer;
    text-align: left;
    text-decoration: none;
    color: var(--text);
    transition: all 0.18s ease;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
}
.guide-tab-btn:hover {
    border-color: var(--secondary);
    transform: translateY(-1px);
}
.guide-tab-btn.active {
    background: var(--primary);
    border-color: var(--primary);
    color: #FFFFFF;
    box-shadow: 0 8px 20px rgba(var(--primary-rgb), 0.24);
}
.guide-tab-icon {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background: rgba(var(--primary-rgb), 0.10);
    color: var(--primary);
}
.guide-tab-btn.active .guide-tab-icon {
    background: rgba(255, 255, 255, 0.18);
    color: #FFE79A;
}
.guide-tab-title {
    font-weight: 700;
    font-size: 15.5px;
    line-height: 1.25;
}
.guide-tab-sub {
    font-size: 12.2px;
    opacity: 0.80;
    margin-top: 3px;
    line-height: 1.4;
}
.guide-panel { display: none; }
.guide-panel.active { display: block; }

.guide-step-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.guide-step-card {
    background: #FFFFFF;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 20px 22px;
    display: flex;
    gap: 16px;
    align-items: flex-start;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
}
.guide-step-card.is-special {
    border-left: 4px solid #0F766E;
    background: #FCFFFE;
}
.guide-step-card.is-discipline {
    border-left: 4px solid #B45309;
    background: #FFFDF9;
}
.guide-step-badge {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: var(--primary);
    color: #FFFFFF;
    font-weight: 700;
    font-size: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.guide-step-card.is-special .guide-step-badge {
    background: #0F766E;
}
.guide-step-card.is-discipline .guide-step-badge {
    background: #B45309;
}
.guide-step-body { flex: 1; min-width: 0; }
.guide-step-body h3 {
    margin: 0 0 6px;
    font-size: 16.5px;
    color: var(--primary);
}
.guide-step-card.is-special .guide-step-body h3 { color: #0F766E; }
.guide-step-card.is-discipline .guide-step-body h3 { color: #92400E; }
.guide-step-body p {
    margin: 0 0 8px;
    font-size: 14.5px;
    line-height: 1.68;
    color: var(--text);
}
.guide-step-body ul {
    margin: 6px 0 0;
    padding-left: 20px;
    font-size: 14px;
    line-height: 1.72;
    color: var(--text-muted);
}
.guide-step-body ul li {
    margin-bottom: 4px;
}
.guide-step-body ul li strong { color: var(--text); }

.guide-tip-box {
    background: #F8FAFC;
    border: 1px solid var(--border);
    border-left: 4px solid var(--accent);
    border-radius: 8px;
    padding: 14px 18px;
    margin-top: 18px;
    font-size: 14px;
    line-height: 1.7;
}
.guide-cta-bar {
    margin-top: 20px;
    padding: 16px 20px;
    background: var(--surface-soft);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}
.faq-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 14px;
    margin-top: 14px;
}
.faq-item {
    background: #FFFFFF;
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 16px 18px;
}
.faq-item h4 {
    margin: 0 0 6px;
    font-size: 14.5px;
    color: var(--primary);
}
.faq-item p {
    margin: 0;
    font-size: 13.5px;
    line-height: 1.65;
    color: var(--text-muted);
}
@media (max-width: 820px) {
    .guide-tabs { grid-template-columns: 1fr; }
    .faq-grid { grid-template-columns: 1fr; }
    .guide-step-card { flex-direction: column; gap: 10px; }
}
</style>

<section class="student-banner" style="padding:30px 0;">
    <div class="container">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px;">
            <div>
                <div style="display:inline-flex; align-items:center; gap:6px; background:rgba(255,255,255,0.14); border:1px solid rgba(255,255,255,0.24); padding:3px 12px; border-radius:999px; font-size:12px; color:#FFE79A; font-weight:600; margin-bottom:8px;">
                    <?= svg_icon('book', 13) ?> คู่มือการใช้งานอย่างเป็นทางการ · <?= e($s['school_name']) ?> · v<?= e(ST_PORTAL_VERSION) ?>
                </div>
                <h1 style="margin:0; font-size:24px; color:#FFFFFF;">คู่มือการใช้งานระบบ StudentTest Web Portal</h1>
                <p style="margin:5px 0 0; color:#DCE7F9; font-size:14.5px;">
                    ขั้นตอนการปฏิบัติงานครบวงจรทั้ง 3 บทบาท — ฝ่ายวิชาการ ครูผู้สอน/ครูที่ปรึกษา/<?= e($saDeptName) ?> และนักเรียน/ผู้ปกครอง
                </p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a href="about.php" class="btn btn-ghost-light btn-sm">
                    <?= svg_icon('info', 15) ?> เกี่ยวกับระบบ
                </a>
            </div>
        </div>
    </div>
</section>

<main class="section">
    <div class="container" style="max-width:1040px;">

        <!-- แถบเลือกบทบาทการใช้งาน 3 ฝั่ง -->
        <div class="guide-tabs" role="tablist" aria-label="เลือกบทบาทคู่มือการใช้งาน">
            <a href="guide.php?role=admin" class="guide-tab-btn <?= $role === 'admin' ? 'active' : '' ?>" data-role="admin">
                <div class="guide-tab-icon"><?= svg_icon('shield', 22) ?></div>
                <div>
                    <div class="guide-tab-title">1. คู่มือฝ่ายวิชาการ</div>
                    <div class="guide-tab-sub">5 หมวดหลัก: ข้อมูล/ลงทะเบียน ครูที่ปรึกษา ตารางสอน/สอบ รับข้อสอบ อนุมัติ ปพ.5/ปพ.6 อัปเดตระบบ</div>
                </div>
            </a>

            <a href="guide.php?role=teacher" class="guide-tab-btn <?= $role === 'teacher' ? 'active' : '' ?>" data-role="teacher">
                <div class="guide-tab-icon"><?= svg_icon('book', 22) ?></div>
                <div>
                    <div class="guide-tab-title">2. คู่มือครูผู้สอน &amp; ที่ปรึกษา</div>
                    <div class="guide-tab-sub">4 หมวดหลัก (เก็บคะแนน/ปพ.5/OMR) + ครูที่ปรึกษา (ปพ.6/เยี่ยมบ้าน) + <?= e($saDeptName) ?> (กน.01–04)</div>
                </div>
            </a>

            <a href="guide.php?role=student" class="guide-tab-btn <?= $role === 'student' ? 'active' : '' ?>" data-role="student">
                <div class="guide-tab-icon"><?= svg_icon('user', 22) ?></div>
                <div>
                    <div class="guide-tab-title">3. คู่มือนักเรียนและผู้ปกครอง</div>
                    <div class="guide-tab-sub">6 หมวดหลัก: ประกาศ ตารางเรียน ปฏิทินสอบ วิชา/สอบย่อย/เกรด ผลสอบกลาง คะแนนความประพฤติ</div>
                </div>
            </a>
        </div>

        <!-- =================================================================
             แท็บที่ 1 : คู่มือฝ่ายวิชาการ (School Admin)
             ================================================================= -->
        <section id="panel-admin" class="guide-panel <?= $role === 'admin' ? 'active' : '' ?>">
            <div class="card" style="margin-bottom:18px;">
                <div class="card-header">
                    <h2><?= svg_icon('shield', 19) ?> คู่มือการปฏิบัติงานสำหรับฝ่ายวิชาการ / ทะเบียนวัดผล</h2>
                    <span class="badge badge-published">จัดโครงสร้างเป็น 5 หมวดหลักครบวงจร</span>
                </div>
                <div class="card-body">
                    <p style="margin:0; font-size:14.5px; color:var(--text-muted); line-height:1.7;">
                        เมนูหลังบ้านฝ่ายวิชาการถูกจัดระเบียบเป็น <strong>5 หมวดหลัก–หมวดย่อย</strong> เพื่อให้บริหารงานโรงเรียนได้อย่างครบวงจร ตั้งแต่ตั้งค่ากลุ่มสาระการเรียนรู้และลงทะเบียนเรียนรายห้อง แต่งตั้งครูที่ปรึกษาและ<?= e($saDeptName) ?> จัดตารางสอน–ตารางสอบ ตรวจรับข้อสอบจากครู อนุมัติเกรด ปพ.5 พิมพ์ใบ ปพ.6 และเอกสารราชการ A4 ฟอนต์ <code>TH Sarabun New</code> ไปจนถึงเลื่อนชั้น สำรองข้อมูล และอัปเดตเวอร์ชันใน 1 คลิก
                    </p>
                </div>
            </div>

            <div class="guide-step-list">
                <div class="guide-step-card">
                    <div class="guide-step-badge">1</div>
                    <div class="guide-step-body">
                        <h3>หมวด 1 : ข้อมูลพื้นฐาน &amp; ลงทะเบียนเรียน (กลุ่มสาระ · ลงทะเบียน · ที่ปรึกษา · <?= e($saDeptName) ?> · ประกาศ)</h3>
                        <p>เข้าสู่ระบบผ่าน <code>/admin_login</code> เพื่อเตรียมฐานข้อมูลและโครงสร้างห้องเรียนของสถานศึกษา:</p>
                        <ul>
                            <li><strong>กลุ่มสาระ / รายวิชา / ครู / นักเรียน:</strong> สร้างหรือปรับแต่ง <strong>กลุ่มสาระการเรียนรู้</strong> (ตั้งต้นครบ 8 กลุ่มสาระหลักตาม สพฐ. + กิจกรรมพัฒนาผู้เรียน) แล้วเพิ่มรายวิชาแยกกลุ่มสาระพร้อมประเภทวิชาและหน่วยกิต รองรับนำเข้า–ส่งออก Excel (<code>.xlsx</code> / <code>.csv</code>) พร้อมเทมเพลต โดยเลขบัตรประจำตัวประชาชนของนักเรียนจะถูกแปลงเป็นค่าแฮช <strong>SHA-256</strong> ทันทีตามหลัก PDPA</li>
                            <li><strong>ลงทะเบียนเรียนรายห้อง:</strong> จัดชุดรายวิชาที่แต่ละห้องเรียนต้องเรียนในแต่ละภาคเรียน แยกตามกลุ่มสาระ กำหนดครูผู้สอน หน่วยกิต และห้องเรียน รองรับลงทะเบียนหลายวิชาพร้อมกัน (Batch), <strong>คัดลอกชุดวิชาข้ามห้อง/ข้ามเทอมในคลิกเดียว</strong> และพิมพ์แผนลงทะเบียนเรียน A4 — ข้อมูลจะเชื่อมเข้าหน้าครูผู้สอน ตารางสอน และหน้านักเรียนอัตโนมัติ</li>
                            <li><strong>กำหนดครูที่ปรึกษาประจำห้อง:</strong> มอบหมายครูที่ปรึกษาหลักและครูที่ปรึกษาร่วม (รองรับ 2 ท่านขึ้นไปต่อห้อง) คัดลอกชุดครูที่ปรึกษาข้ามภาคเรียนได้ทันที เพื่อเปิดเมนูครูที่ปรึกษาและแผงแจ้งเตือนในหน้าครูอัตโนมัติ พร้อมปุ่มทางลัดพิมพ์ <strong>ปพ.6</strong>, รายชื่อห้อง และแบบเยี่ยมบ้าน</li>
                            <li><strong>กำหนด<?= e($saDeptName) ?> / ฝ่ายปกครอง:</strong> ตั้งชื่อหน่วยงานตามที่โรงเรียนใช้งานจริง (เช่น ฝ่ายกิจการนักเรียน / ฝ่ายปกครอง / กลุ่มบริหารงานกิจการนักเรียน) และแต่งตั้งครูผู้รับผิดชอบ เพื่อเปิดเมนู<?= e($saDeptName) ?>ให้ครูท่านนั้นโดยอัตโนมัติ</li>
                            <li><strong>ประกาศข่าวสาร &amp; แจ้งเตือน:</strong> โพสต์ประกาศปักหมุด เลือกกลุ่มเป้าหมาย (ทุกคน / นักเรียน / ครู / แยกระดับชั้นและห้อง) พร้อมดูแลข้อความประกาศของครูผู้สอน</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">2</div>
                    <div class="guide-step-body">
                        <h3>หมวด 2 : ตารางสอน &amp; ตารางสอบ (ตั้งเวลาคาบอิสระ · กันสอนชน · ปฏิทินสอบ)</h3>
                        <p>วางแผนตารางเรียน–ตารางสอนและกำหนดการสอบของทั้งโรงเรียนให้เชื่อมต่อกับหน้าครูและนักเรียนอัตโนมัติ:</p>
                        <ul>
                            <li><strong>จัดตารางสอน–ตารางเรียน (จ.–ศ.):</strong> สามารถ <strong>ตั้งจำนวนคาบได้อิสระ (4–12 คาบ)</strong>, กำหนดเวลาเริ่ม–สิ้นสุดแต่ละคาบ (ค่าเริ่มต้นเริ่ม 09:00 น.) และตำแหน่ง/เวลาพักกลางวันได้เอง ดึงวิชาจากทะเบียนลงทะเบียนเรียนมาจัดลงช่อง มีระบบ <strong>แจ้งเตือนครูสอนชนคาบอัตโนมัติ</strong> และพิมพ์ขนาด <strong>A4 แนวนอน</strong></li>
                            <li><strong>จัดตารางสอบ &amp; ห้องสอบ:</strong> กำหนดวัน เวลา รายวิชา ระดับชั้น ห้องสอบ และกรรมการคุมสอบ เชื่อมต่อแสดงผลบน <strong>ปฏิทินรายเดือน พ.ศ. ของนักเรียน</strong> และหน้าหลักครูผู้สอน พร้อมพิมพ์ประกาศตารางสอบทางการ A4</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">3</div>
                    <div class="guide-step-body">
                        <h3>หมวด 3 : งานจัดสอบ &amp; รับข้อสอบจากครู (เปิดรอบสอบ · กล่องตรวจรับข้อสอบ · นำเข้า .STDB)</h3>
                        <p>บริหารรอบการสอบกลางภาค/ปลายภาคโดยลดงานซ้ำซ้อน ให้ครูผู้สอนส่งข้อสอบเข้ามาให้ฝ่ายวิชาการตรวจรับโดยตรง:</p>
                        <ul>
                            <li><strong>โครงการสอบ &amp; กล่องตรวจรับข้อสอบจากครู:</strong> ฝ่ายวิชาการเปิดรอบการสอบ จากนั้นตรวจสอบรายการข้อสอบที่ครูส่งเข้ามา (จำนวนข้อ/คลัง/เฉลย), <strong>เปิดดูและสั่งพิมพ์ต้นฉบับข้อสอบ ใบเฉลย และกระดาษคำตอบ OMR ได้ทันที</strong>, กดอนุมัติรับข้อสอบหรือส่งกลับให้ครูแก้ไขพร้อมหมายเหตุ, ติดตามรายวิชาที่ลงทะเบียนเรียนแต่ครูยังไม่ส่งข้อสอบ, ส่งออก Excel สรุปแยกชีทรายวิชา และกดเปิด/ปิดประกาศผลสอบ</li>
                            <li><strong>นำเข้า .STDB จากโปรแกรม Desktop:</strong> รองรับการอัปโหลดไฟล์ Web-Export <code>.STDB</code> จากเมนู 5 ของโปรแกรม StudentTest Desktop ควบคู่กับการตรวจบนเว็บได้ทันที</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">4</div>
                    <div class="guide-step-body">
                        <h3>หมวด 4 : วัดผล ตัดเกรด &amp; รายงาน (อนุมัติเกรด ปพ.5 · ศูนย์พิมพ์ A4 &amp; ปพ.6 · ผลประเมิน)</h3>
                        <p>ตรวจรับผลการเรียน ออกเอกสารราชการมาตรฐาน <code>TH Sarabun New</code> และกำกับคุณภาพการวัดผล:</p>
                        <ul>
                            <li><strong>ตรวจสอบ &amp; อนุมัติเกรด (ปพ.5):</strong> ตรวจทานคะแนนเก็บและเกรด 8 ระดับที่ครูบันทึก สั่งพิมพ์ใบ ปพ.5 (A4) และกด <strong>อนุมัติประกาศเกรด</strong> (รายวิชาหรือทั้งหมด) เพื่อแสดงเกรดและ GPA ในหน้านักเรียนและใบ ปพ.6</li>
                            <li><strong>ศูนย์พิมพ์รายงาน &amp; ทะเบียนทางการ (A4):</strong> พิมพ์เอกสารราชการครบชุด ได้แก่ สรุปภาพรวมโครงการ, คะแนนรายวิชา, บัญชีรายชื่อนักเรียน/ใบเซ็นชื่อสอบ/ใบกรอกคะแนน, บัญชีรายชื่อครู/ใบรับ-ส่งซองข้อสอบ, ป้ายติดหน้าห้องสอบ และ <strong>แบบรายงานผลการพัฒนาคุณภาพผู้เรียนรายบุคคล (ปพ.6)</strong> แบบรายคนหรือทั้งห้องเรียน</li>
                            <li><strong>ผลประเมินผู้สอน &amp; ประวัติการพิมพ์:</strong> ดูสรุปผลประเมินครู 5 ด้าน (ไม่ระบุตัวตนนักเรียน) ส่งออก CSV และตรวจสอบบันทึกการพิมพ์ใบรายงานทางการ (เลขที่เอกสาร, IP/เครือข่าย, QR Verify)</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">5</div>
                    <div class="guide-step-body">
                        <h3>หมวด 5 : เลื่อนชั้น สำรองข้อมูล อัปเดตเวอร์ชัน &amp; ตั้งค่า</h3>
                        <p>ดูแลรักษาระบบประจำปีการศึกษา ป้องกันข้อมูลสูญหาย และอัปเดตฟีเจอร์ใหม่อย่างปลอดภัย:</p>
                        <ul>
                            <li><strong>เลื่อนชั้นปีการศึกษา / จบชั้น:</strong> เลื่อนชั้นพร้อมกันทั้งโรงเรียน (รองรับ อ./ป./ม./ปวช./ปวส.) ปรับแก้ปลายทางรายชั้นและกรอกรหัสนักเรียนซ้ำชั้นที่ยกเว้นได้ โดยระบบจะ <strong>สำรองข้อมูลอัตโนมัติก่อนเลื่อนชั้นเสมอ</strong> และคงประวัติผลสอบเดิมของศิษย์เก่าไว้ครบถ้วน</li>
                            <li><strong>สำรอง &amp; กู้คืนข้อมูล (Backup):</strong> แพ็กฐานข้อมูล <code>portal.sqlite</code> + โลโก้/แบนเนอร์ (<code>uploads/</code>) + รูปข้อสอบ (<code>data/exam_media/</code>) + รูปเยี่ยมบ้าน (<code>data/home_visits/</code>) เป็นไฟล์ <code>.ZIP</code> เดียว ดาวน์โหลดเก็บหรือสร้าง Snapshot บนเซิร์ฟเวอร์ และกู้คืนได้ทันทีพร้อม Auto-Backup ก่อนเขียนทับ</li>
                            <li><strong>เกี่ยวกับระบบ &amp; อัปเดตเวอร์ชัน (เฉพาะฝ่ายวิชาการ):</strong> ตรวจเช็กเวอร์ชันล่าสุดจาก GitHub และกด <strong>อัปเดตอัตโนมัติใน 1 คลิก</strong> (หรืออัปโหลดไฟล์ <code>.ZIP</code> แบบออฟไลน์) พร้อมสำรองข้อมูลอัตโนมัติและปกป้องข้อมูลโรงเรียน <code>data/</code> กับ <code>uploads/</code> 100%</li>
                            <li><strong>ตั้งค่าหน้าเว็บ ธีมสี &amp; ผู้ลงนาม:</strong> กำหนดชื่อ/ตราประจำสถานศึกษา ชุดสีธีม รูปแบบการล็อกอินนักเรียน หัวข้อประเมิน 5 ด้าน ชื่อผู้ลงนามทางการ (หัวหน้ากลุ่มบริหารงานวิชาการ / ผู้อำนวยการ) URL สำหรับ QR Code และป้ายชื่อเครือข่ายตาม IP</li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="guide-cta-bar">
                <div>
                    <strong>พร้อมเริ่มตั้งค่าสถานศึกษาและบริหารงานวิชาการแล้วหรือยัง?</strong>
                    <div style="font-size:13px; color:var(--text-muted);">เข้าสู่ระบบฝ่ายวิชาการเพื่อจัดการกลุ่มสาระ ลงทะเบียนเรียน โครงการสอบ และอนุมัติเกรด</div>
                </div>
                <a href="<?= is_admin_logged_in() ? 'admin/index.php' : 'admin_login.php' ?>" class="btn btn-primary">
                    <?= svg_icon('shield', 16) ?> <?= is_admin_logged_in() ? 'ไปหน้าหลังบ้านฝ่ายวิชาการ' : 'เข้าสู่ระบบฝ่ายวิชาการ' ?>
                </a>
            </div>
        </section>

        <!-- =================================================================
             แท็บที่ 2 : คู่มือครูผู้สอน ครูที่ปรึกษา และฝ่ายกิจการนักเรียน (Teacher)
             ================================================================= -->
        <section id="panel-teacher" class="guide-panel <?= $role === 'teacher' ? 'active' : '' ?>">
            <div class="card" style="margin-bottom:18px;">
                <div class="card-header">
                    <h2><?= svg_icon('book', 19) ?> คู่มือการปฏิบัติงานสำหรับครูผู้สอน ครูที่ปรึกษา และ<?= e($saDeptName) ?></h2>
                    <span class="badge badge-published">4 หมวดหลัก + 2 บทบาทพิเศษอัตโนมัติ · รองรับทุกอุปกรณ์</span>
                </div>
                <div class="card-body">
                    <p style="margin:0; font-size:14.5px; color:var(--text-muted); line-height:1.7;">
                        ระบบครูผู้สอนแบ่งงานเป็น <strong>4 หมวดหลัก</strong> ครอบคลุมตั้งแต่เช็คชื่อเวลาเรียน เก็บคะแนนรายชิ้นงานเฉลี่ยปรับสเกลและตัดเกรด ปพ.5 ออกข้อสอบย่อย/ส่งข้อสอบกลาง และตรวจกระดาษคำตอบ OMR บนเบราว์เซอร์ นอกจากนี้ หากครูได้รับมอบหมายเป็น <strong>ครูที่ปรึกษาประจำห้อง</strong> หรือ <strong>ครูประจำ<?= e($saDeptName) ?></strong> เมนูเฉพาะและแผงแจ้งเตือนจะปรากฏขึ้นโดยอัตโนมัติทันทีเมื่อเข้าสู่ระบบ
                    </p>
                </div>
            </div>

            <div class="guide-step-list">
                <div class="guide-step-card">
                    <div class="guide-step-badge">1</div>
                    <div class="guide-step-body">
                        <h3>หมวด 1 : การสอน เวลาเรียน &amp; ประกาศ (ตารางสอน · เช็คชื่อครบ 6 สถานะ · ประกาศถึงนักเรียน)</h3>
                        <p>เข้าสู่ระบบผ่าน <code>/teacher_login</code> ด้วยรหัสประจำตัวครู เพื่อจัดการรายวิชาที่ได้รับมอบหมายจากทะเบียนลงทะเบียนเรียน:</p>
                        <ul>
                            <li><strong>ภาพรวมงานสอนและแผงแจ้งเตือน:</strong> แสดงรายวิชาและห้องเรียนที่รับผิดชอบ ตารางสอบ/ภาระคุมสอบ พร้อมแผงแจ้งเตือนครูที่ปรึกษาและ<?= e($saDeptName) ?>ด้านบน (กรณีมีบทบาทดังกล่าว) และปุ่มทางลัดครบทุกขั้นตอน</li>
                            <li><strong>ตารางสอนของฉัน:</strong> แสดงตารางสอนประจำสัปดาห์ จ.–ศ. ตามเวลาคาบที่โรงเรียนกำหนด พร้อมปุ่มพิมพ์ <strong>A4 แนวนอน</strong></li>
                            <li><strong>เช็คชื่อ &amp; บันทึกเวลาเรียน:</strong> เช็คชื่อรายวัน/รายคาบครบทั้ง 6 สถานะ (<strong>มา / สาย / ลาป่วย / ลากิจ / ขาด / หนีเรียน</strong>) มีปุ่ม <strong>มาเรียนทั้งหมด 1 คลิก</strong> คำนวณร้อยละเวลาเรียนสะสม แจ้งเตือนนักเรียนที่มีเวลาเรียน <strong>&lt;80% (เสี่ยง มส.)</strong> เชื่อมโยงคะแนนความประพฤติตามเกณฑ์ของ<?= e($saDeptName) ?>อัตโนมัติ ส่งออก Excel และพิมพ์รายงาน A4</li>
                            <li><strong>ประกาศถึงนักเรียน:</strong> อ่านประกาศจากฝ่ายวิชาการ และโพสต์ข่าวประกาศ การบ้าน หรือนัดหมายส่งตรงถึงนักเรียนตามระดับชั้นและห้องเรียน</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">2</div>
                    <div class="guide-step-body">
                        <h3>หมวด 2 : เก็บคะแนนรายชิ้นงาน (เฉลี่ยปรับสเกลอัตโนมัติ) &amp; ตัดเกรด ปพ.5</h3>
                        <p>รวบรวมคะแนนเก็บทุกชิ้นงานและคำนวณเกรดประจำภาคเรียนอย่างแม่นยำในที่เดียว:</p>
                        <ul>
                            <li><strong>เก็บคะแนนรายชิ้นงาน (ก่อนกลางภาค / กลางภาค / หลังกลางภาค / ปลายภาค):</strong> เพิ่มใบงาน การบ้าน สมุดจด หรือสอบปฏิบัติได้ไม่จำกัด ไม่ว่าจะตั้งคะแนนเต็มดิบกี่คะแนน ระบบจะเฉลี่ยปรับสเกลให้ตรงตามน้ำหนักโครงสร้าง ปพ.5 อัตโนมัติด้วยสูตร <code>(คะแนนดิบรวม ÷ เต็มดิบรวม) × น้ำหนักโครงสร้าง</code> พร้อมปุ่ม <strong>ดึงคะแนนจากข้อสอบย่อย OMR ใน 1 คลิก</strong>, ส่งออก Excel และเปิดให้นักเรียนตรวจเช็กงานค้างส่งได้</li>
                            <li><strong>สมุดเก็บคะแนน &amp; ตัดเกรด ปพ.5:</strong> กำหนดโครงสร้างน้ำหนัก 4 ช่องรวม 100 คะแนนและหน่วยกิต ซิงก์คะแนนเฉลี่ยจากชิ้นงานย่อยหรือดึงคะแนน OMR อัตโนมัติ ตัดเกรด 8 ระดับ (<strong>4, 3.5, 3, 2.5, 2, 1.5, 1, 0</strong>) และสถานะ <strong>ร / มส.</strong> แบบเรียลไทม์ เตือนเวลาเรียน &lt;80% พิมพ์ใบ <strong>ปพ.5 (A4)</strong> และส่งออก Excel ได้ทันที</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">3</div>
                    <div class="guide-step-body">
                        <h3>หมวด 3 : ออกข้อสอบย่อย ส่งข้อสอบกลางให้วิชาการ &amp; ตรวจ OMR อัตโนมัติ</h3>
                        <p>จัดสอบปรนัยครบวงจรด้วยมาตรฐานกระดาษคำตอบและกระดาษคำถามเดียวกับโปรแกรม Desktop 100%:</p>
                        <ul>
                            <li><strong>ออกข้อสอบย่อย &amp; ส่งข้อสอบกลางให้ฝ่ายวิชาการ:</strong> แยกชัด 2 โหมด ได้แก่ <strong>(1) ข้อสอบย่อยรายวิชา (อิสระไม่อิงฝ่ายวิชาการ)</strong> สร้างได้ไม่จำกัดชุด พิมพ์/ตรวจ OMR ดึงคะแนนเข้า ปพ.5 และเปิด/ปิดแสดงผลแยกตามรายวิชาในหน้านักเรียนได้เอง และ <strong>(2) สอบกลาง (กลางภาค/ปลายภาค)</strong> ครูกำหนดจำนวนข้อสอบเองแล้วกดส่งให้ฝ่ายวิชาการตรวจรับ พร้อมติดตามสถานะอนุมัติหรือหมายเหตุส่งกลับแก้ไข</li>
                            <li><strong>คลังข้อสอบ &amp; สุ่มชุดข้อสอบ 1–6 ชุด:</strong> เพิ่มข้อสอบ 4 ตัวเลือกแนบรูปภาพในพื้นที่ปลอดภัย นำเข้า–ส่งออก Excel สุ่มชุด 1–6 ชุด พิมพ์กระดาษคำถาม A4 (2 คอลัมน์ + หน้าปก + Code 39) และใบเฉลย หรือกรอก/วางเฉลยเองสำหรับข้อสอบ Word/PDF</li>
                            <li><strong>สร้างกระดาษคำตอบ OMR:</strong> เลือกจำนวนข้อได้ทั้ง <strong>ตามข้อจริง / 10 / 20 / 25 / 50 / 80 / 100 ข้อ และกำหนดเอง (1–100 ข้อ)</strong>, ขนาด A4 เต็มแผ่น หรือครึ่ง A4 (2 แผ่น/หน้า), 7 โทนสีมาตรฐาน, ฝนรหัสนักเรียนล่วงหน้า และพิมพ์ <strong>Template เปล่า</strong></li>
                            <li><strong>ตรวจข้อสอบ OMR อัตโนมัติ (Browser CV):</strong> ประมวลผลบนเบราว์เซอร์ 100% รองรับอัปโหลดหลายภาพพร้อมกันและกล้องมือถือ/Webcam สด, โหมด Auto-Save, เตือนสแกนซ้ำ และแก้ไขคะแนนรายบุคคล (สีเขียว=ถูก, สีแดง=ผิด, สีส้ม=ว่าง/ซ้ำ)</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">4</div>
                    <div class="guide-step-body">
                        <h3>หมวด 4 : รายงานผลคะแนนสอบ &amp; พิมพ์รายชื่อนักเรียนอเนกประสงค์ (A4)</h3>
                        <p>ออกเอกสารสรุปผลและใบรายชื่อช่วยสอนขนาด A4 ฟอนต์ <code>TH Sarabun New</code> ได้ในคลิกเดียว:</p>
                        <ul>
                            <li><strong>รายงานผลคะแนนสอบรายวิชา:</strong> แสดงสถิติวัดผลครบถ้วน (เข้าสอบ/ขาดสอบ, สูงสุด/ต่ำสุด, เฉลี่ย, S.D., ร้อยละผ่านเกณฑ์, ระดับคุณภาพ) พร้อมปุ่ม <strong>พิมพ์แบบรายงานทางการ A4</strong> (ลงนาม 3 ระดับ) และส่งออก Excel</li>
                            <li><strong>พิมพ์รายชื่อนักเรียน / เช็คชื่อ:</strong> เลือกรูปแบบเอกสารได้ 4 แบบ คือ <strong>ใบกรอกคะแนน 5 ช่อง</strong>, <strong>ใบกรอกคะแนน 10 ช่อง</strong>, <strong>ใบเช็คชื่อ 15 ช่อง</strong> และ <strong>ใบเซ็นชื่อเข้าห้องสอบ</strong> แยกตามห้องเรียน</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card is-special">
                    <div class="guide-step-badge">5</div>
                    <div class="guide-step-body">
                        <h3>ระบบครูที่ปรึกษาประจำชั้น การดูแลช่วยเหลือนักเรียน &amp; พิมพ์ ปพ.6 (แสดงอัตโนมัติตามห้องที่ปรึกษา)</h3>
                        <p>เมื่อฝ่ายวิชาการกำหนดห้องที่ปรึกษาให้ครู ระบบจะเปิด <strong>หมวดครูที่ปรึกษา</strong> และแผงแจ้งเตือนบนหน้าหลักให้อัตโนมัติ (รองรับครูที่ปรึกษาร่วมหลายคน):</p>
                        <ul>
                            <li><strong>แดชบอร์ดแจ้งเตือน 0 / ร / มส. และเวลาเรียนไม่พอ:</strong> แสดงรายชื่อนักเรียนที่ติด 0/ร/มส. พร้อมชื่อรายวิชาและครูผู้สอน และวิชาที่เวลาเรียน &lt;80% เสี่ยง มส., ตัวกรองกลุ่มเสี่ยง/ติดมาร์ค/ยังไม่เยี่ยมบ้าน, ส่งออก Excel และบันทึกผลประเมินคุณลักษณะ/อ่านคิดวิเคราะห์/กิจกรรมสำหรับ <strong>ปพ.6</strong> (พร้อมปุ่มเติมค่าเริ่มต้น 1 คลิก)</li>
                            <li><strong>เช็คชื่อคาบโฮมรูม / เข้าแถวตอนเช้า:</strong> เช็คชื่อรายวันแยกช่วง (เข้าแถวตอนเช้า / คาบโฮมรูม / โฮมรูมบ่าย) ครบทั้ง 6 สถานะรวม <strong>หนีเรียน</strong> ปุ่มมาทุกคน 1 คลิก แสดงเบอร์ผู้ปกครองและป้ายมาร์คดูแลระหว่างเช็คชื่อ ส่งออก Excel และพิมพ์รายงาน A4</li>
                            <li><strong>แฟ้มดูแลช่วยเหลือนักเรียนรายบุคคล:</strong> แก้ไขประวัตินักเรียนและข้อมูลผู้ปกครองเพิ่มเติมภายหลังได้ (กรณีวิชาการดึงรายชื่อจาก Excel), มาร์คกลุ่มคัดกรอง 4 กลุ่ม สพฐ. (<strong>ปกติ / เฝ้าระวัง / ดูแลเร่งด่วน / กลุ่มพิเศษ</strong>) พร้อมป้ายข้อความติดชื่อ, บันทึกไทม์ไลน์พฤติกรรมและการขอคำปรึกษาพร้อมคะแนนความประพฤติและปุ่มส่งต่อเคสให้<?= e($saDeptName) ?>, บันทึกการเยี่ยมบ้านพร้อมอัปโหลดภาพถ่ายในพื้นที่ปิดกั้น PDPA และพิมพ์ <strong>แบบบันทึกการเยี่ยมบ้าน A4</strong></li>
                            <li><strong>พิมพ์ ปพ.6 &amp; รายชื่อห้อง 5 รูปแบบ (A4):</strong> พิมพ์ <strong>แบบรายงานผลการพัฒนาคุณภาพผู้เรียนรายบุคคล (ปพ.6)</strong> ได้ทั้งรายคนและทั้งห้องเรียน (1 คนต่อ 1 หน้า A4 ช่องลงนามปรับรองรับครูที่ปรึกษา 1 คน หรือ 2+ คนอัตโนมัติ) พร้อมพิมพ์รายชื่อห้อง 5 แบบ (โฮมรูม 20 ช่อง, ประชุมผู้ปกครอง, รับทุน/เอกสาร, ทำเนียบห้องและเบอร์ผู้ปกครอง, กรอกคะแนน 10 ช่อง) และพิมพ์รายงานส่ง<?= e($saDeptName) ?></li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card is-discipline">
                    <div class="guide-step-badge">6</div>
                    <div class="guide-step-body">
                        <h3>ระบบ<?= e($saDeptName) ?> / ฝ่ายปกครอง &amp; หนังสือราชการสารบรรณไทย (แสดงอัตโนมัติสำหรับครูประจำฝ่าย)</h3>
                        <p>เมื่อฝ่ายวิชาการแต่งตั้งครูให้ปฏิบัติหน้าที่ประจำ<?= e($saDeptName) ?> ระบบจะเปิดเมนูเฉพาะสำหรับกำกับดูแลความประพฤติทั้งโรงเรียน:</p>
                        <ul>
                            <li><strong>ศูนย์ควบคุมคะแนนความประพฤติทั้งโรงเรียน &amp; รับเคสส่งต่อ:</strong> ติดตามนักเรียนที่คะแนนต่ำกว่าเกณฑ์ตักเตือน/เชิญผู้ปกครอง/ทัณฑ์บน, ตรวจสอบสถิติการหนีเรียน, รับเคสส่งต่อจากครูที่ปรึกษา และบันทึกตัด/เพิ่มคะแนนความประพฤติด่วนใน 1 คลิกจากคลังกฎระเบียบ (อัปเดตให้หน้านักเรียนและครูที่ปรึกษาเห็นทันที)</li>
                            <li><strong>ตั้งเกณฑ์หักคะแนนจากการเช็คชื่อ &amp; คลังกฎระเบียบ:</strong> ปรับชื่อหน่วยงาน ชื่อหัวหน้าฝ่าย ระดับเกณฑ์คะแนน และกำหนดแต้มหักอัตโนมัติจากการเช็คชื่อแต่ละสถานะ (<strong>มา / สาย / ลาป่วย / ลากิจ / ขาด / หนีเรียน</strong>) รวมถึงเพิ่ม–แก้ไขคลังกฎระเบียบของโรงเรียนได้อิสระ</li>
                            <li><strong>ศูนย์พิมพ์หนังสือราชการสารบรรณไทย A4 (6 รูปแบบ · เลือกหัวตราครุฑ / ตราโรงเรียน / ไม่ใส่ตราได้):</strong> พิมพ์ได้ทันทีทั้ง <strong>แบบ กน.01</strong> (บันทึกการสอบสวนพฤติกรรม), <strong>แบบ กน.03</strong> (หนังสือเชิญผู้ปกครองพบเพื่อปรึกษาหารือตามระเบียบงานสารบรรณ), <strong>แบบ กน.04</strong> (หนังสือทำทัณฑ์บนนักเรียน), <strong>หนังสือแจ้งประชุมผู้ปกครองพร้อมใบตอบรับด้านล่าง</strong> (ฉบับกลางหรือเติมชื่อทั้งห้อง), รายงานสรุปความประพฤติรายห้อง และใบประวัติคะแนนความประพฤติรายบุคคล</li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="guide-tip-box">
                <strong>ข้อแนะนำเพื่อให้การสแกนตรวจ OMR แม่นยำสูงสุด:</strong>
                วางกระดาษคำตอบบนพื้นเรียบสีเข้มตัดกับกระดาษขาว, ถ่ายภาพจากมุมตรงในที่แสงสว่างสม่ำเสมอให้เห็น <strong>กรอบตารางทั้ง 3 ส่วน (หัวกระดาษ, คำแนะนำ/ชุดข้อสอบ, กรอบคำตอบ)</strong> ครบทั้งแผ่นโดยไม่ถูกนิ้วบังขอบกรอบ หากรอยดินสอจางสามารถเลื่อนแถบ <strong>ความไวในการอ่านรอยฝน</strong> แล้วกดปุ่ม <strong>ตรวจซ้ำ</strong> ได้ทันที
            </div>

            <div class="guide-cta-bar">
                <div>
                    <strong>พร้อมเข้าสู่ระบบครูผู้สอน ครูที่ปรึกษา และตรวจข้อสอบ OMR แล้วหรือยัง?</strong>
                    <div style="font-size:13px; color:var(--text-muted);">เข้าสู่ระบบด้วยรหัสประจำตัวครูเพื่อเริ่มปฏิบัติงานได้ทันที</div>
                </div>
                <a href="<?= is_teacher_logged_in() ? 'teacher/index.php' : 'teacher_login.php' ?>" class="btn btn-success">
                    <?= svg_icon('book', 16) ?> <?= is_teacher_logged_in() ? 'ไปหน้าหลักระบบครูผู้สอน' : 'เข้าสู่ระบบครูผู้สอน' ?>
                </a>
            </div>
        </section>

        <!-- =================================================================
             แท็บที่ 3 : คู่มือนักเรียนและผู้ปกครอง (Student & Parent)
             ================================================================= -->
        <section id="panel-student" class="guide-panel <?= $role === 'student' ? 'active' : '' ?>">
            <div class="card" style="margin-bottom:18px;">
                <div class="card-header">
                    <h2><?= svg_icon('user', 19) ?> คู่มือการใช้งานสำหรับนักเรียนและผู้ปกครอง</h2>
                    <span class="badge badge-published">จัดแบ่งเป็น 6 หมวดหลักใช้งานง่าย</span>
                </div>
                <div class="card-body">
                    <p style="margin:0; font-size:14.5px; color:var(--text-muted); line-height:1.7;">
                        เมื่อนักเรียนเข้าสู่ระบบผ่าน <code>/student_login</code> ด้วยรหัสนักเรียนและข้อมูลยืนยันตัวตนตามมาตรฐาน PDPA (SHA-256) จะสามารถใช้งานศูนย์บริการนักเรียนที่จัดหมวดหมู่ชัดเจนครบทั้ง <strong>6 หมวดหลัก</strong> ได้แก่ ข่าวประกาศ, ตารางเรียน จ.–ศ., ปฏิทินและตารางสอบ, รายวิชา/สอบย่อย/เวลาเรียนและเกรด ปพ.5, ผลสอบกลางและประวัติย้อนหลัง และคะแนนความประพฤติ
                    </p>
                </div>
            </div>

            <div class="guide-step-list">
                <div class="guide-step-card">
                    <div class="guide-step-badge">1</div>
                    <div class="guide-step-body">
                        <h3>หมวด 1 : ข่าวประกาศจากฝ่ายวิชาการและครูผู้สอน</h3>
                        <p>ติดตามประกาศสำคัญของโรงเรียนและแจ้งเตือนจากครูประจำวิชาในหน้าเดียว:</p>
                        <ul>
                            <li>แสดงเฉพาะประกาศที่ตรงกับระดับชั้นและห้องเรียนของนักเรียน พร้อมแถบปักหมุดด้านบนสำหรับข่าวเร่งด่วน</li>
                            <li>สามารถกรองดูประกาศแยกตามแหล่งที่มาได้ (<strong>ทั้งหมด / ฝ่ายวิชาการ / ครูผู้สอน</strong>)</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">2</div>
                    <div class="guide-step-body">
                        <h3>หมวด 2 : ตารางเรียนประจำสัปดาห์ (จ.–ศ.)</h3>
                        <p>ตรวจสอบคาบเรียนทั้งหมดของห้องเรียนตนเองตามช่วงเวลาจริงของโรงเรียนพร้อมไฮไลต์วันปัจจุบัน:</p>
                        <ul>
                            <li>แสดงรหัสวิชา ชื่อรายวิชา ครูผู้สอน และห้องเรียนครบทั้งวันจันทร์ถึงวันศุกร์ รองรับสลับดูตามภาคเรียน</li>
                            <li>กดปุ่ม <strong>พิมพ์ตารางเรียน (A4 แนวนอน)</strong> เพื่อสั่งพิมพ์หรือบันทึกเป็นไฟล์ PDF ใช้งานได้ทันที</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">3</div>
                    <div class="guide-step-body">
                        <h3>หมวด 3 : ปฏิทินการสอบรายเดือน &amp; ตารางสอบส่วนตัว</h3>
                        <p>วางแผนเตรียมตัวสอบล่วงหน้าอย่างเป็นระบบด้วยปฏิทินภาษาไทย (พ.ศ.):</p>
                        <ul>
                            <li>แสดง <strong>ปฏิทินรายเดือน</strong> พร้อมป้ายรายวิชาในแต่ละวันและแถบนับถอยหลังวันสอบที่ใกล้จะมาถึง</li>
                            <li>ดูรายละเอียดเวลาสอบ ห้องสอบ และหมายเหตุ พร้อมปุ่ม <strong>พิมพ์ตารางสอบส่วนตัว (A4)</strong></li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">4</div>
                    <div class="guide-step-body">
                        <h3>หมวด 4 : รายวิชาที่ลงทะเบียน คะแนนสอบย่อย เวลาเรียน &amp; เกรด (ปพ.5 / GPA)</h3>
                        <p>ตรวจสอบความก้าวหน้าการเรียน ชิ้นงานค้างส่ง สิทธิ์เข้าสอบ และผลการเรียนประจำภาคเรียนอย่างโปร่งใส:</p>
                        <ul>
                            <li>แสดง <strong>รายวิชาที่ลงทะเบียนเรียนประจำห้อง</strong> แยกตามกลุ่มสาระการเรียนรู้ พร้อมคะแนนเก็บรายชิ้นงาน (ช่วยให้ตรวจสอบได้ว่าส่งงานครบหรือค้างส่งชิ้นใด) และ <strong>ผลคะแนนข้อสอบย่อยรายวิชา</strong> ที่ครูผู้สอนเปิดแสดงผล</li>
                            <li>แสดง <strong>เกรดประจำภาคเรียน (4, 3.5, 3, ..., 0, ร, มส.)</strong> เฉพาะวิชาที่ฝ่ายวิชาการอนุมัติประกาศแล้ว พร้อมคำนวณ <strong>เกรดเฉลี่ยประจำภาคเรียน (GPA)</strong> และหน่วยกิตรวมอัตโนมัติ</li>
                            <li>ดูสรุป <strong>สถิติเวลาเรียนรายวิชา</strong> (มา / สาย / ลาป่วย / ลากิจ / ขาด / หนีเรียน และร้อยละการเข้าเรียน) พร้อมแจ้งเตือนหากมีวิชาที่เวลาเรียนต่ำกว่า 80% และกด <strong>พิมพ์ใบเกรดและเวลาเรียน (A4)</strong></li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">5</div>
                    <div class="guide-step-body">
                        <h3>หมวด 5 : ผลสอบกลาง ประเมินผู้สอน ประวัติย้อนหลัง &amp; QR รับรองเอกสาร</h3>
                        <p>ตรวจสอบผลคะแนนสอบโครงการกลาง (กลางภาค / ปลายภาค) พร้อมกราฟวิเคราะห์:</p>
                        <ul>
                            <li>หากสถานศึกษาเปิดระบบประเมินครูผู้สอน ให้ทำแบบประเมิน 5 ด้าน (ไม่เปิดเผยชื่อผู้ประเมิน) เพื่อปลดล็อกคะแนนและดูกราฟเปรียบเทียบค่าเฉลี่ยระดับชั้น</li>
                            <li>สลับดูผลสอบย้อนหลังทุกภาคเรียนได้จากแถบหมวดย่อยด้านบน และกด <strong>พิมพ์ใบรายงานผลสอบทางการ (A4)</strong> ที่มี <strong>QR Code รับรองเอกสาร (SHA-256)</strong> สำหรับตรวจสอบความถูกต้องที่ <code>/verify</code></li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card is-discipline">
                    <div class="guide-step-badge">6</div>
                    <div class="guide-step-body">
                        <h3>หมวด 6 : คะแนนความประพฤติ &amp; ประวัติการตัด/เพิ่มคะแนน (<?= e($saDeptName) ?>)</h3>
                        <p>นักเรียนและผู้ปกครองสามารถตรวจสอบสถานะความประพฤติและรายละเอียดการหักหรือเพิ่มคะแนนได้ตลอดเวลา:</p>
                        <ul>
                            <li>แสดง <strong>คะแนนความประพฤติคงเหลือ</strong> (จากคะแนนตั้งต้น เช่น 100 คะแนน), คะแนนความดี/จิตอาสาที่ได้รับ (<strong>+</strong>) และคะแนนที่ถูกตัดรวม (<strong>-</strong>) แยกทั้งฝั่งพฤติกรรมและฝั่งเช็คชื่อ (สาย/ขาด/หนีเรียน)</li>
                            <li>แสดงเกณฑ์หักคะแนนของสถานศึกษา พร้อมตาราง <strong>ประวัติรายการตัดและเพิ่มคะแนนทุกครั้ง</strong> ระบุวันที่ ประเภท เหตุผล และผู้บันทึกอย่างชัดเจน (ระบบปกปิดบันทึกความลับทางแนะแนว/การขอคำปรึกษาโดยอัตโนมัติตามหลัก PDPA)</li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="guide-cta-bar">
                <div>
                    <strong>ต้องการตรวจสอบผลสอบ เกรด คะแนนความประพฤติ หรือยืนยันเอกสาร?</strong>
                    <div style="font-size:13px; color:var(--text-muted);">เลือกดำเนินการจากปุ่มทางลัดด้านขวานี้ได้ทันที</div>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="verify.php" class="btn btn-secondary">
                        <?= svg_icon('verified', 16) ?> ตรวจสอบเอกสาร (QR)
                    </a>
                    <a href="<?= is_student_logged_in() ? 'student_dashboard.php' : 'student_login.php' ?>" class="btn btn-primary">
                        <?= svg_icon('login', 16) ?> <?= is_student_logged_in() ? 'เปิดศูนย์บริการนักเรียน' : 'เข้าสู่ระบบนักเรียน' ?>
                    </a>
                </div>
            </div>
        </section>

        <!-- =================================================================
             คำถามที่พบบ่อยและเคล็ดลับการพิมพ์ (แสดงทุกบทบาท)
             ================================================================= -->
        <div class="card" style="margin-top:28px;">
            <div class="card-header">
                <h2><?= svg_icon('info', 18) ?> คำถามที่พบบ่อย &amp; เคล็ดลับการใช้งาน</h2>
            </div>
            <div class="card-body">
                <div class="faq-grid">
                    <div class="faq-item">
                        <h4>1. ทำอย่างไรไม่ให้พิมพ์ติด URL และวันที่ของเบราว์เซอร์ที่ขอบกระดาษ A4?</h4>
                        <p>ในหน้าต่างสั่งพิมพ์ของ Chrome / Edge ให้คลิก <strong>การตั้งค่าเพิ่มเติม (More settings)</strong> แล้วนำเครื่องหมายถูกออกจากช่อง <strong>ส่วนหัวและส่วนท้าย (Headers and footers)</strong> และเปิด <strong>กราฟิกพื้นหลัง (Background graphics)</strong> เบราว์เซอร์จะจำค่านี้ไว้สำหรับการพิมพ์ครั้งถัดไป</p>
                    </div>
                    <div class="faq-item">
                        <h4>2. เปิดกล้องมือถือสแกน OMR ไม่ได้ เกิดจากอะไร?</h4>
                        <p>เบราว์เซอร์บนสมาร์ตโฟนและ iPad กำหนดความปลอดภัยให้เปิดกล้องสดได้เฉพาะเว็บไซต์ที่เข้าผ่าน <strong>HTTPS</strong> (หรือ <code>localhost</code>) เท่านั้น หากใช้งานบน HTTP ทั่วไป สามารถใช้ปุ่ม <strong>เลือกภาพกระดาษคำตอบ</strong> แล้วถ่ายรูปจากแอปกล้องมือถืออัปโหลดตรวจแทนได้ทันที</p>
                    </div>
                    <div class="faq-item">
                        <h4>3. กระดาษคำตอบ OMR ของเว็บกับโปรแกรม Desktop ใช้แทนกันได้หรือไม่?</h4>
                        <p><strong>ใช้แทนกันได้ 100%</strong> ทั้งสองระบบใช้มาตรฐานกระดาษขนาด <code>794×1123</code> แถบดำ 55 ขีด และกรอบตาราง 3 ส่วนตรงกันทุกพิกัด รองรับ <strong>ตามข้อจริง / 10 / 20 / 25 / 50 / 80 / 100 ข้อ และกำหนดเอง (1–100 ข้อ)</strong> พิมพ์จากเว็บไปตรวจบน Desktop หรือพิมพ์จาก Desktop มาตรวจบนเว็บได้ทันที</p>
                    </div>
                    <div class="faq-item">
                        <h4>4. ไฟล์ Excel (.xlsx / .csv) ภาษาไทยเปิดแล้วเพี้ยนหรือไม่?</h4>
                        <p>ไฟล์ <code>.xlsx</code> ที่ระบบสร้างใช้มาตรฐาน OOXML แท้ เปิดใน Microsoft Excel, LibreOffice และ Google Sheets ได้ทันทีโดยภาษาไทยและรหัสนักเรียน/เลขบัตร 13 หลักไม่แปลงเป็นเลขยกกำลัง ส่วนไฟล์ CSV รองรับทั้ง UTF-8 และภาษาไทย Windows-874 อัตโนมัติ</p>
                    </div>
                    <div class="faq-item">
                        <h4>5. ต้องติดตั้งฟอนต์ TH Sarabun ในเครื่องก่อนพิมพ์ ปพ.5 / ปพ.6 / กน.01–04 หรือไม่?</h4>
                        <p><strong>ไม่ต้องติดตั้งเพิ่ม</strong> ระบบฝังฟอนต์มาตรฐาน <strong>TH Sarabun New</strong> (ครบ 4 น้ำหนัก: ปกติ หนา เอียง หนาเอียง) ไว้ในเว็บเซิร์ฟเวอร์โดยตรง พร้อมปรับสัดส่วนให้ตรงกับเอกสารราชการขนาด 16 pt พิมพ์ได้สวยตรงมาตรฐานเดียวกันทั้ง Windows, macOS, iPad และมือถือ</p>
                    </div>
                    <div class="faq-item">
                        <h4>6. ฝ่ายวิชาการจะอัปเดตเวอร์ชันใหม่ของระบบได้อย่างไร ข้อมูลจะหายหรือไม่?</h4>
                        <p>เข้าสู่ระบบฝ่ายวิชาการแล้วไปที่ <strong>หมวด 5 → เกี่ยวกับระบบ &amp; อัปเดตเวอร์ชัน</strong> กดตรวจเช็กเวอร์ชันและอัปเดตอัตโนมัติใน <strong>1 คลิก</strong> (หรืออัปโหลดไฟล์ <code>.ZIP</code> แบบออฟไลน์) ระบบจะสำรองข้อมูลอัตโนมัติก่อนอัปเดตทุกครั้ง และไม่เขียนทับโฟลเดอร์ <code>data/</code> และ <code>uploads/</code></p>
                    </div>
                </div>
            </div>
        </div>

    </div>
</main>

<?php render_public_footer(); ?>
