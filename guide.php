<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_portal_installed();

$s = get_settings();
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
    font-size: 16px;
    line-height: 1.25;
}
.guide-tab-sub {
    font-size: 12.5px;
    opacity: 0.78;
    margin-top: 2px;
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
.guide-step-body { flex: 1; min-width: 0; }
.guide-step-body h3 {
    margin: 0 0 6px;
    font-size: 16.5px;
    color: var(--primary);
}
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
                    <?= svg_icon('book', 13) ?> คู่มือการใช้งานอย่างเป็นทางการ · <?= e($s['school_name']) ?>
                </div>
                <h1 style="margin:0; font-size:24px; color:#FFFFFF;">คู่มือการใช้งานระบบ StudentTest Web Portal</h1>
                <p style="margin:5px 0 0; color:#DCE7F9; font-size:14.5px;">
                    ขั้นตอนการปฏิบัติงานอย่างละเอียดครบทั้ง 3 บทบาท — ฝ่ายวิชาการ ครูผู้สอน และนักเรียน/ผู้ปกครอง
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
                    <div class="guide-tab-sub">5 หมวดหลัก: ข้อมูล ประกาศ ตารางสอน/สอบ OMR อนุมัติเกรด ปพ.5</div>
                </div>
            </a>

            <a href="guide.php?role=teacher" class="guide-tab-btn <?= $role === 'teacher' ? 'active' : '' ?>" data-role="teacher">
                <div class="guide-tab-icon"><?= svg_icon('book', 22) ?></div>
                <div>
                    <div class="guide-tab-title">2. คู่มือครูผู้สอน</div>
                    <div class="guide-tab-sub">4 หมวดหลัก: ตารางสอน เช็คชื่อ ตัดเกรด ปพ.5 ออกข้อสอบ/OMR</div>
                </div>
            </a>

            <a href="guide.php?role=student" class="guide-tab-btn <?= $role === 'student' ? 'active' : '' ?>" data-role="student">
                <div class="guide-tab-icon"><?= svg_icon('user', 22) ?></div>
                <div>
                    <div class="guide-tab-title">3. คู่มือนักเรียนและผู้ปกครอง</div>
                    <div class="guide-tab-sub">5 หมวดหลัก: ประกาศ ตารางเรียน ปฏิทินสอบ เกรด/เวลาเรียน ผลสอบ</div>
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
                        เมนูหลังบ้านฝ่ายวิชาการถูกจัดระเบียบเป็น <strong>5 หมวดหลัก–หมวดย่อย</strong> เพื่อให้ค้นหาและปฏิบัติงานได้สะดวก ตั้งแต่เตรียมข้อมูลพื้นฐาน ประกาศข่าวสาร จัดตารางสอน–ตารางสอบ งานจัดสอบ/OMR ไปจนถึงตรวจสอบและอนุมัติเกรด ปพ.5 และพิมพ์เอกสารราชการ A4
                    </p>
                </div>
            </div>

            <div class="guide-step-list">
                <div class="guide-step-card">
                    <div class="guide-step-badge">1</div>
                    <div class="guide-step-body">
                        <h3>หมวดข้อมูลพื้นฐาน &amp; ประกาศ (ข้อมูลตั้งต้นและข่าวประชาสัมพันธ์)</h3>
                        <p>เข้าสู่ระบบผ่าน <code>/admin_login</code> แล้วเตรียมฐานข้อมูลของสถานศึกษาในหมวดที่ 1:</p>
                        <ul>
                            <li><strong>ข้อมูลพื้นฐาน (วิชา/ครู/นร.):</strong> เพิ่มหรือนำเข้าจำนวนมากจาก Excel (<code>.xlsx</code> / <code>.csv</code>) พร้อมเทมเพลตดาวน์โหลด โดยเลขบัตรประจำตัวประชาชนของนักเรียนจะถูกแปลงเป็นค่าแฮช <strong>SHA-256</strong> อัตโนมัติตามหลัก PDPA</li>
                            <li><strong>จัดการประกาศข่าวสาร:</strong> โพสต์ประกาศแจ้งเตือนพร้อมปักหมุดและเลือกกลุ่มเป้าหมาย (ทุกคน / เฉพาะนักเรียน / เฉพาะครู / ระบุระดับชั้นและห้อง) รวมถึงดูแลข้อความประกาศของครูผู้สอนได้จากหน้าเดียว</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">2</div>
                    <div class="guide-step-body">
                        <h3>หมวดตารางสอน &amp; ตารางสอบ (จ.–ศ. 8 คาบ และปฏิทินสอบ)</h3>
                        <p>วางแผนการเรียนการสอนและกำหนดการสอบของทั้งโรงเรียนให้เชื่อมต่อกับหน้าครูและนักเรียนอัตโนมัติ:</p>
                        <ul>
                            <li><strong>จัดตารางสอน–ตารางเรียน:</strong> คลิกเลือกช่องวัน จ.–ศ. คาบ 1–8 เพื่อกำหนดวิชา ครูผู้สอน และห้องเรียน ระบบมีตัวตรวจสอบและ <strong>แจ้งเตือนคาบสอนชนของครูอัตโนมัติ</strong> พร้อมพิมพ์ตารางเรียนและตารางสอนขนาด <strong>A4 แนวนอน</strong></li>
                            <li><strong>จัดตารางสอบ &amp; ห้องสอบ:</strong> กำหนดวัน เวลา รายวิชา ระดับชั้น ห้องสอบ และกรรมการคุมสอบ เชื่อมต่อแสดงผลบน <strong>ปฏิทินรายเดือนและตารางสอบของนักเรียน</strong> และหน้าหลักครูผู้สอน พร้อมพิมพ์ประกาศตารางสอบ A4</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">3</div>
                    <div class="guide-step-body">
                        <h3>หมวดงานจัดสอบ &amp; OMR (โครงการสอบ · มอบหมายวิชา · นำเข้า .STDB)</h3>
                        <p>บริหารจัดการโครงการสอบกลางภาค ปลายภาค หรือสอบย่อยในแต่ละภาคเรียน:</p>
                        <ul>
                            <li><strong>โครงการสอบ &amp; มอบหมายวิชา:</strong> สร้างโครงการสอบ มอบหมายรายวิชาและครูผู้สอน ติดตามจำนวนนักเรียนที่ตรวจแล้วแบบเรียลไทม์ ส่งออก Excel สรุปแยกชีทรายวิชา และกดเปิด/ปิดประกาศผลสอบออนไลน์</li>
                            <li><strong>นำเข้า .STDB จากโปรแกรม Desktop:</strong> รองรับการอัปโหลดไฟล์ Web-Export <code>.STDB</code> จากเมนู 5 ของโปรแกรม StudentTest Desktop ควบคู่กับการตรวจบนเว็บได้ทันที</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">4</div>
                    <div class="guide-step-body">
                        <h3>หมวดวัดผลตัดเกรด &amp; รายงาน (อนุมัติเกรด ปพ.5 · ศูนย์พิมพ์ A4 · ผลประเมิน)</h3>
                        <p>ตรวจสอบผลการเรียน ออกเอกสารราชการ และกำกับมาตรฐานการวัดผลของสถานศึกษา:</p>
                        <ul>
                            <li><strong>ตรวจสอบ &amp; อนุมัติเกรด (ปพ.5):</strong> ตรวจทานตารางเก็บคะแนนและเกรด 8 ระดับที่ครูแต่ละวิชาบันทึกไว้ สั่งพิมพ์ใบ ปพ.5 (A4) และกด <strong>อนุมัติประกาศเกรด</strong> (รายวิชาหรืออนุมัติทั้งหมด) เพื่อแสดงเกรดและ GPA ในหน้านักเรียน</li>
                            <li><strong>ศูนย์พิมพ์รายงาน &amp; ทะเบียน (A4):</strong> พิมพ์เอกสารราชการครบชุด ได้แก่ สรุปภาพรวมโครงการ, รายงานคะแนนรายวิชา, บัญชีรายชื่อนักเรียน/ใบเซ็นชื่อสอบ/ใบกรอกคะแนน, บัญชีรายชื่อครู/ใบรับ-ส่งซองข้อสอบ และ <strong>ป้ายติดหน้าห้องสอบ</strong></li>
                            <li><strong>ผลประเมิน &amp; ประวัติพิมพ์:</strong> ดูคะแนนประเมินครูผู้สอน 5 ด้าน (ไม่ระบุตัวตนนักเรียน) ส่งออก CSV และตรวจสอบประวัติการพิมพ์ใบรายงานทางการ (เลขที่เอกสาร, IP/เครือข่าย, QR Verify)</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">5</div>
                    <div class="guide-step-body">
                        <h3>หมวดเลื่อนชั้น สำรองข้อมูล &amp; ตั้งค่า (เลื่อนชั้นปี · สำรอง/กู้คืน .ZIP · ตั้งค่าเว็บ)</h3>
                        <p>ดูแลรักษาระบบและปรับแต่งสถานศึกษาอย่างปลอดภัยในหมวดที่ 5:</p>
                        <ul>
                            <li><strong>เลื่อนชั้นปีการศึกษา / จบชั้น:</strong> กดเลื่อนชั้นประจำปีพร้อมกันทั้งโรงเรียน (รองรับ อ./ป./ม./ปวช./ปวส.) ปรับแก้ปลายทางรายชั้นและกรอกรหัสนักเรียนซ้ำชั้นที่ยกเว้นได้ โดยระบบจะ<strong>สำรองข้อมูลอัตโนมัติก่อนเลื่อนชั้นเสมอ</strong> และคงประวัติผลสอบเดิมของศิษย์เก่าไว้ครบถ้วน</li>
                            <li><strong>สำรอง &amp; กู้คืนข้อมูล (Backup):</strong> ดาวน์โหลดไฟล์สำรอง <code>.ZIP</code> (รวมฐานข้อมูล + โลโก้ + รูปข้อสอบ) เก็บลงเครื่องหรือสร้างจุด Snapshot บนเซิร์ฟเวอร์ และกู้คืนได้ทันทีในคลิกเดียว</li>
                            <li><strong>ตั้งค่าหน้าเว็บ &amp; ฟอร์มพิมพ์:</strong> กำหนดชื่อ/ตราประจำสถานศึกษา ธีมสี รูปแบบการล็อกอินนักเรียน หัวข้อประเมิน 5 ด้าน และชื่อ <strong>หัวหน้ากลุ่มบริหารงานวิชาการ / ผู้อำนวยการ</strong> สำหรับช่องลงนามเอกสาร A4 ทุกฉบับ</li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="guide-cta-bar">
                <div>
                    <strong>พร้อมเริ่มตั้งค่าและจัดการโครงการสอบแล้วหรือยัง?</strong>
                    <div style="font-size:13px; color:var(--text-muted);">เข้าสู่ระบบฝ่ายวิชาการเพื่อจัดการข้อมูลโรงเรียน โครงการสอบ และประกาศผล</div>
                </div>
                <a href="<?= is_admin_logged_in() ? 'admin/index.php' : 'admin_login.php' ?>" class="btn btn-primary">
                    <?= svg_icon('shield', 16) ?> <?= is_admin_logged_in() ? 'ไปหน้าหลังบ้านฝ่ายวิชาการ' : 'เข้าสู่ระบบฝ่ายวิชาการ' ?>
                </a>
            </div>
        </section>

        <!-- =================================================================
             แท็บที่ 2 : คู่มือครูผู้สอน (Teacher)
             ================================================================= -->
        <section id="panel-teacher" class="guide-panel <?= $role === 'teacher' ? 'active' : '' ?>">
            <div class="card" style="margin-bottom:18px;">
                <div class="card-header">
                    <h2><?= svg_icon('book', 19) ?> คู่มือการปฏิบัติงานสำหรับครูผู้สอน / ครูประจำวิชา</h2>
                    <span class="badge badge-published">4 หมวดหลัก · ใช้งานได้ทุกอุปกรณ์ (PC · Mac · iPad · มือถือ)</span>
                </div>
                <div class="card-body">
                    <p style="margin:0; font-size:14.5px; color:var(--text-muted); line-height:1.7;">
                        ระบบครูผู้สอนจัดแบ่งงานเป็น <strong>4 หมวดหลัก–หมวดย่อย</strong> ครบวงจรบนเบราว์เซอร์ ตั้งแต่ดูตารางสอน เช็คชื่อเวลาเรียน ประกาศถึงนักเรียน เก็บคะแนนและตัดเกรดอัตโนมัติ (ปพ.5) ออกข้อสอบ พิมพ์และตรวจกระดาษคำตอบ OMR จนถึงพิมพ์รายงานและรายชื่อนักเรียนขนาด A4
                    </p>
                </div>
            </div>

            <div class="guide-step-list">
                <div class="guide-step-card">
                    <div class="guide-step-badge">1</div>
                    <div class="guide-step-body">
                        <h3>หมวดการสอน เวลาเรียน &amp; ประกาศ (ตารางสอน · เช็คชื่อ · แจ้งเตือนนักเรียน)</h3>
                        <p>เข้าสู่ระบบผ่าน <code>/teacher_login</code> เพื่อจัดการงานสอนประจำวันได้ทันที:</p>
                        <ul>
                            <li><strong>ภาพรวมรายวิชาที่รับผิดชอบ:</strong> แสดงประกาศจากฝ่ายวิชาการ รายวิชาที่ได้รับมอบหมาย ตารางสอบและภาระงานคุมสอบ พร้อมปุ่มทางลัดครบทุกขั้นตอน</li>
                            <li><strong>ตารางสอนของฉัน:</strong> แสดงตารางสอนรายสัปดาห์ จ.–ศ. (8 คาบ) ที่ฝ่ายวิชาการจัดไว้ พร้อมปุ่มพิมพ์ <strong>A4 แนวนอน</strong></li>
                            <li><strong>เช็คชื่อ &amp; เวลาเรียน:</strong> บันทึกการเข้าเรียนรายวัน/รายคาบ (มา/สาย/ลา/ขาด) มีปุ่ม <strong>มาเรียนทั้งหมด</strong> ในคลิกเดียว คำนวณร้อยละการเข้าเรียนสะสม พร้อมป้ายแจ้งเตือนนักเรียนที่มีเวลาเรียน <strong>&lt;80% (เสี่ยง มส.)</strong> ส่งออก Excel และพิมพ์รายงานสรุปเวลาเรียน A4 ได้ทันที</li>
                            <li><strong>ประกาศถึงนักเรียน:</strong> อ่านประกาศจากฝ่ายวิชาการ และโพสต์ข่าวประกาศ การบ้าน หรือนัดหมายส่งตรงถึงนักเรียนตามระดับชั้นและห้องเรียน</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">2</div>
                    <div class="guide-step-body">
                        <h3>หมวดเก็บคะแนน &amp; ตัดเกรด ปพ.5 (กรอกคะแนน · ดึงคะแนน OMR · ตัดเกรด 8 ระดับ)</h3>
                        <p>ไปที่เมนู <strong>เก็บคะแนน &amp; ตัดเกรด (ปพ.5)</strong> เพื่อรวบรวมคะแนนตลอดภาคเรียนในที่เดียว:</p>
                        <ul>
                            <li>กำหนด <strong>อัตราส่วนคะแนน 4 ช่องรวม 100 คะแนน</strong> (เช่น เก็บก่อนกลางภาค / กลางภาค / เก็บหลังกลางภาค / ปลายภาค) พร้อมหน่วยกิตของรายวิชา</li>
                            <li>รองรับปุ่ม <strong>ดึงคะแนนสอบ OMR เข้าช่องคะแนนอัตโนมัติ</strong> โดยปรับสเกลสัดส่วนให้ตรงคะแนนเต็มของช่องที่เลือกทันที ไม่ต้องกรอกซ้ำ</li>
                            <li>คำนวณคะแนนรวมและ <strong>ตัดเกรดมาตรฐาน 8 ระดับ (4, 3.5, 3, 2.5, 2, 1.5, 1, 0)</strong> แบบเรียลไทม์ พร้อมรองรับสถานะพิเศษ <strong>ร / มส.</strong> แสดงคำเตือนเวลาเรียน &lt;80% รายบุคคล พิมพ์ใบ <strong>ปพ.5 (A4)</strong> และส่งออก Excel ได้ทันที</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">3</div>
                    <div class="guide-step-body">
                        <h3>หมวดงานออกข้อสอบ &amp; OMR (คลังข้อสอบ · สุ่มชุด · กระดาษ OMR · ตรวจอัตโนมัติ)</h3>
                        <p>ปฏิบัติงานจัดสอบปรนัยครบทุกขั้นตอนด้วยมาตรฐานเดียวกับโปรแกรม Desktop 100%:</p>
                        <ul>
                            <li><strong>คลังข้อสอบ:</strong> เพิ่มข้อสอบ 4 ตัวเลือก แนบรูปภาพอย่างปลอดภัย หรือนำเข้า/ส่งออกด้วย Excel (<code>.xlsx</code> / <code>.csv</code>)</li>
                            <li><strong>สร้างชุดข้อสอบ &amp; เฉลย:</strong> สุ่มชุดข้อสอบ 1–6 ชุดพร้อมพิมพ์กระดาษคำถาม A4 (2 คอลัมน์ + หน้าปก + Code 39) และใบเฉลย หรือกรอก/วางเฉลยเองสำหรับข้อสอบ Word/PDF</li>
                            <li><strong>สร้างกระดาษคำตอบ OMR:</strong> เลือกจำนวนข้อได้ทั้ง <strong>ตามข้อจริง / 20 / 50 / 80 / 100 ข้อ</strong>, ขนาด A4 เต็มแผ่น หรือครึ่ง A4 (2 แผ่น/หน้า), 7 โทนสีมาตรฐาน, ฝนรหัสนักเรียนล่วงหน้า และพิมพ์ <strong>Template เปล่า</strong> สำหรับฝึกฝน</li>
                            <li><strong>ตรวจข้อสอบ OMR อัตโนมัติ:</strong> ประมวลผลบนเบราว์เซอร์ 100% รองรับอัปโหลดชุดภาพและกล้องมือถือ/Webcam สด, โหมด Auto-Save, เตือนสแกนซ้ำ และแก้ไขคะแนนรายบุคคล (สีเขียว=ถูก, สีแดง=ผิด, สีส้ม=ว่าง/ซ้ำ)</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">4</div>
                    <div class="guide-step-body">
                        <h3>หมวดรายงาน พิมพ์เอกสาร &amp; คู่มือ (รายงานสอบ A4 · รายชื่ออเนกประสงค์ · Excel)</h3>
                        <p>ออกเอกสารสรุปผลและแบบฟอร์มช่วยสอนขนาด A4 ฟอนต์สารบรรณได้ในคลิกเดียว:</p>
                        <ul>
                            <li><strong>รายงานผลคะแนนสอบ:</strong> แสดงสถิติวัดผลครบถ้วน (เข้าสอบ/ขาดสอบ, สูงสุด/ต่ำสุด, เฉลี่ย, S.D., ร้อยละผ่านเกณฑ์) พร้อมปุ่ม <strong>พิมพ์แบบรายงานทางการ A4</strong> (ลงนาม 3 ระดับ) และส่งออก Excel</li>
                            <li><strong>พิมพ์รายชื่อนักเรียน / เช็คชื่อ:</strong> เลือกรูปแบบเอกสารได้ 4 แบบ คือ <strong>ใบกรอกคะแนน 5 ช่อง</strong>, <strong>ใบกรอกคะแนน 10 ช่อง</strong>, <strong>ใบเช็คชื่อ 15 ช่อง</strong> และ <strong>ใบเซ็นชื่อเข้าห้องสอบ</strong> แยกตามห้องเรียน</li>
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
                    <strong>พร้อมเข้าสู่ระบบจัดการข้อสอบและตรวจ OMR แล้วหรือยัง?</strong>
                    <div style="font-size:13px; color:var(--text-muted);">เข้าสู่ระบบครูผู้สอนด้วยรหัสประจำตัวครูเพื่อเริ่มปฏิบัติงานได้ทันที</div>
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
                    <span class="badge badge-published">จัดแบ่งเป็น 5 หมวดหลักใช้งานง่าย</span>
                </div>
                <div class="card-body">
                    <p style="margin:0; font-size:14.5px; color:var(--text-muted); line-height:1.7;">
                        เมื่อนักเรียนเข้าสู่ระบบผ่าน <code>/student_login</code> ด้วยรหัสนักเรียนและข้อมูลยืนยันตัวตนตามมาตรฐาน PDPA (SHA-256) จะสามารถใช้งานศูนย์บริการนักเรียนที่จัดหมวดหมู่ชัดเจนครบทั้ง <strong>5 หมวดหลัก</strong> ได้แก่ ข่าวประกาศ, ตารางเรียน จ.–ศ., ปฏิทินและตารางสอบ, เวลาเรียนและเกรด ปพ.5 และผลคะแนนสอบพร้อมประวัติย้อนหลัง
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
                        <p>ตรวจสอบคาบเรียนทั้ง 8 คาบของห้องเรียนตนเองพร้อมเน้นไฮไลต์วันปัจจุบัน:</p>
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
                        <h3>หมวด 4 : สถิติเวลาเรียน &amp; ผลการเรียน (เกรด ปพ.5 / GPA)</h3>
                        <p>ตรวจสอบผลการเรียนประจำภาคเรียนและสิทธิ์เข้าสอบอย่างโปร่งใส:</p>
                        <ul>
                            <li>แสดง <strong>เกรดประจำภาคเรียน (4, 3.5, 3, ..., 0, ร, มส.)</strong> เฉพาะวิชาที่ฝ่ายวิชาการอนุมัติประกาศแล้ว พร้อมคำนวณ <strong>เกรดเฉลี่ยประจำภาคเรียน (GPA)</strong> และหน่วยกิตรวมอัตโนมัติ</li>
                            <li>ดูสรุป <strong>สถิติเวลาเรียนรายวิชา</strong> (มา/สาย/ลา/ขาด/ร้อยละ) พร้อมแจ้งเตือนหากมีวิชาที่เวลาเรียนต่ำกว่า 80% และประวัติการเช็คชื่อล่าสุด</li>
                            <li>กดปุ่ม <strong>พิมพ์ใบเกรดและเวลาเรียน (A4)</strong> เพื่อดาวน์โหลดเอกสารสรุปผลการเรียนทางการ</li>
                        </ul>
                    </div>
                </div>

                <div class="guide-step-card">
                    <div class="guide-step-badge">5</div>
                    <div class="guide-step-body">
                        <h3>หมวด 5 : ผลคะแนนสอบ ประเมินผู้สอน ประวัติย้อนหลัง &amp; QR รับรองเอกสาร</h3>
                        <p>ตรวจสอบผลคะแนนสอบรายโครงการ (กลางภาค / ปลายภาค) พร้อมกราฟวิเคราะห์:</p>
                        <ul>
                            <li>หากสถานศึกษาเปิดระบบประเมินครูผู้สอน ให้ทำแบบประเมิน 5 ด้าน (ไม่เปิดเผยชื่อผู้ประเมิน) เพื่อปลดล็อกคะแนนและดูกราฟเปรียบเทียบค่าเฉลี่ยระดับชั้น</li>
                            <li>สลับดูผลสอบย้อนหลังทุกภาคเรียนได้จากแถบหมวดย่อยด้านบน และกด <strong>พิมพ์ใบรายงานผลสอบทางการ (A4)</strong> ที่มี <strong>QR Code รับรองเอกสาร (SHA-256)</strong> สำหรับตรวจสอบที่ <code>/verify</code></li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="guide-cta-bar">
                <div>
                    <strong>ต้องการตรวจสอบผลสอบหรือยืนยันความถูกต้องของเอกสาร?</strong>
                    <div style="font-size:13px; color:var(--text-muted);">เลือกดำเนินการจากปุ่มทางลัดด้านขวานี้ได้ทันที</div>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="verify.php" class="btn btn-secondary">
                        <?= svg_icon('verified', 16) ?> ตรวจสอบเอกสาร (QR)
                    </a>
                    <a href="<?= is_student_logged_in() ? 'student_dashboard.php' : 'student_login.php' ?>" class="btn btn-primary">
                        <?= svg_icon('login', 16) ?> <?= is_student_logged_in() ? 'ดูผลสอบของฉัน' : 'เข้าสู่ระบบตรวจสอบผลสอบ' ?>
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
                        <p><strong>ใช้แทนกันได้ 100%</strong> ทั้งสองระบบใช้มาตรฐานกระดาษขนาด <code>794×1123</code> แถบดำ 55 ขีด และกรอบตาราง 3 ส่วนตรงกันทุกพิกัด พร้อมตัวเลือกขนาดกระดาษตามข้อจริง / 20 / 50 / 80 / 100 ข้อ สามารถพิมพ์จากเว็บไปตรวจบน Desktop หรือพิมพ์จาก Desktop มาตรวจบนเว็บได้ทันที</p>
                    </div>
                    <div class="faq-item">
                        <h4>4. ไฟล์ Excel (.xlsx / .csv) ภาษาไทยเปิดแล้วเพี้ยนหรือไม่?</h4>
                        <p>ไฟล์ <code>.xlsx</code> ที่ระบบสร้างใช้มาตรฐาน OOXML แท้ เปิดใน Microsoft Excel, LibreOffice และ Google Sheets ได้ทันทีโดยภาษาไทยและรหัสนักเรียน/เลขบัตร 13 หลักไม่แปลงเป็นเลขยกกำลัง ส่วนไฟล์ CSV รองรับทั้ง UTF-8 และภาษาไทย Windows-874 อัตโนมัติ</p>
                    </div>
                </div>
            </div>
        </div>

    </div>
</main>

<?php render_public_footer(); ?>

