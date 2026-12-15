<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/changelog.php';
require_portal_installed();

$s = get_settings();
$recentPatches = array_slice(get_portal_changelog(), 0, 3);
render_head('เกี่ยวกับระบบและผู้พัฒนา', '');
?>
<body>
<?php render_public_navbar('about'); ?>

<section class="student-banner" style="padding:30px 0;">
    <div class="container">
        <div style="display:flex; align-items:center; gap:18px; flex-wrap:wrap;">
            <img src="assets/img/app-icon.png" alt="StudentTest Icon" style="width:74px; height:74px; border-radius:16px; box-shadow:0 8px 22px rgba(0,0,0,0.28);">
            <div>
                <div style="display:inline-flex; align-items:center; gap:6px; background:rgba(255,255,255,0.14); border:1px solid rgba(255,255,255,0.24); padding:3px 11px; border-radius:999px; font-size:12px; color:#FFE79A; font-weight:600; margin-bottom:6px;">
                    <?= svg_icon('verified', 13) ?> Open Source · MIT License · v<?= e(ST_PORTAL_VERSION) ?>
                </div>
                <h1 style="margin:0; font-size:23px; color:#fff;">เกี่ยวกับระบบ StudentTest และผู้พัฒนา</h1>
                <p style="margin:4px 0 0; color:#DCE7F9; font-size:14px;">
                    ซอฟต์แวร์เสรีเพื่อสนับสนุนงานวัดผลและประเมินผลทางการศึกษาของสถานศึกษาไทย
                </p>
            </div>
        </div>
    </div>
</section>

<main class="section">
    <div class="container" style="max-width:960px;">
        <div class="card" style="margin-bottom:22px;">
            <div class="card-header">
                <h2><?= svg_icon('award', 19) ?> คำประกาศเจตนารมณ์ของผู้พัฒนา</h2>
            </div>
            <div class="card-body" style="font-size:15.5px; line-height:1.85; color:var(--text);">
                <p style="margin:0 0 14px;">
                    โครงการ <strong>StudentTest</strong> และ <strong>StudentTest Web Portal</strong> พัฒนาขึ้นโดย <strong>kuromineko_dev</strong> ด้วยเจตนารมณ์อันแน่วแน่ในการสนับสนุนงานวิชาการและงานวัดผลประเมินผลของสถานศึกษาในประเทศไทย ให้มีระบบจัดการการสอบ ตรวจข้อสอบอัตโนมัติ (OMR) และประกาศผลสอบออนไลน์ที่มีคุณภาพ ปลอดภัย และตรวจสอบความถูกต้องได้จริง <strong>โดยให้บริการใช้งานฟรีอย่างเต็มรูปแบบไม่มีค่าใช้จ่าย</strong>
                </p>
                <p style="margin:0;">
                    ซอร์สโค้ดทั้งหมดของโครงการเผยแพร่อย่างเสรีภายใต้สัญญาอนุญาต <strong>MIT License</strong> เพื่อเปิดกว้างให้สถานศึกษา ครูผู้สอน นักพัฒนา และผู้สนใจทุกท่านสามารถนำไปติดตั้งใช้งาน ศึกษา ปรับแต่ง และพัฒนาต่อยอดได้อย่างอิสระ <strong>โดยไม่มีเงื่อนไขหรือข้อจำกัดด้านลิขสิทธิ์</strong>
                </p>
            </div>
        </div>

        <div class="steps-grid" style="margin:0 0 22px;">
            <div class="step-card">
                <div class="step-num">1</div>
                <h3>ใช้งานฟรีเต็มรูปแบบ</h3>
                <p>ไม่มีระบบล็อกฮาร์ดแวร์ ไม่มีค่าลิขสิทธิ์รายปี และไม่จำกัดจำนวนนักเรียนหรือโครงการสอบ</p>
            </div>
            <div class="step-card">
                <div class="step-num">2</div>
                <h3>พัฒนาต่อยอดได้โดยไม่มีเงื่อนไข</h3>
                <p>เปิดเผยซอร์สโค้ดทั้งหมดภายใต้ MIT License ให้ทุกโรงเรียนปรับแต่งและต่อยอดได้อย่างเสรี</p>
            </div>
            <div class="step-card">
                <div class="step-num">3</div>
                <h3>ปลอดภัยและเชื่อถือได้</h3>
                <p>คุ้มครองข้อมูลส่วนบุคคลตามหลัก PDPA พร้อม QR Code และรหัส SHA-256 สำหรับยืนยันเอกสาร</p>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2><?= svg_icon('user', 19) ?> ข้อมูลผู้พัฒนาและแหล่งซอร์สโค้ดอย่างเป็นทางการ</h2>
            </div>
            <div class="card-body">
                <div class="audit-grid">
                    <div class="audit-item">
                        <div class="audit-label"><?= svg_icon('award', 14) ?> ผู้พัฒนา (Developer)</div>
                        <div class="audit-val" style="color:var(--primary); font-size:16px;">kuromineko_dev</div>
                    </div>
                    <div class="audit-item">
                        <div class="audit-label"><?= svg_icon('shield', 14) ?> สัญญาอนุญาต (License)</div>
                        <div class="audit-val">MIT License (Copyright &copy; 2026 kuromineko_dev)</div>
                    </div>
                    <div class="audit-item">
                        <div class="audit-label"><?= svg_icon('clipboard', 14) ?> โปรแกรมเดสก์ท็อป (Windows WPF / OMR)</div>
                        <div class="audit-val" style="font-size:13.5px;">
                            <a href="https://github.com/kuromineko/student-test" target="_blank" rel="noopener noreferrer" style="color:var(--secondary); text-decoration:underline;">
                                github.com/kuromineko/student-test
                            </a>
                        </div>
                    </div>
                    <div class="audit-item">
                        <div class="audit-label"><?= svg_icon('globe', 14) ?> ระบบเว็บประกาศผลสอบ (PHP Web Portal)</div>
                        <div class="audit-val" style="font-size:13.5px;">
                            <a href="https://github.com/kuromineko/StudentTest-Webportal" target="_blank" rel="noopener noreferrer" style="color:var(--secondary); text-decoration:underline;">
                                github.com/kuromineko/StudentTest-Webportal
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!empty($recentPatches)): ?>
            <div class="card" style="margin-top:22px;">
                <div class="card-header" style="flex-wrap:wrap; gap:8px;">
                    <h2><?= svg_icon('history', 19) ?> อัปเดตเวอร์ชันล่าสุด (Recent Patch Notes)</h2>
                    <a href="https://github.com/<?= e(ST_GITHUB_REPO) ?>/blob/main/CHANGELOG.md" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
                        <?= svg_icon('globe', 14) ?> ดูประวัติครบทุกเวอร์ชัน
                    </a>
                </div>
                <div class="card-body" style="display:flex; flex-direction:column; gap:12px;">
                    <?php foreach ($recentPatches as $rel): ?>
                        <div style="border:1px solid var(--border); border-left:4px solid var(--primary); border-radius:8px; padding:12px 16px; background:#FAFBFD;">
                            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px; margin-bottom:6px;">
                                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                    <span class="badge badge-published"><?= e($rel['tag']) ?></span>
                                    <strong style="font-size:14.5px; color:var(--primary);"><?= e($rel['title']) ?></strong>
                                </div>
                                <?php if ($rel['date'] !== ''): ?>
                                    <span style="font-size:12px; color:var(--text-muted);"><?= e(format_thai_date_only($rel['date'])) ?></span>
                                <?php endif; ?>
                            </div>
                            <ul style="margin:0; padding-left:0; list-style:none; display:flex; flex-direction:column; gap:4px; font-size:13px; line-height:1.6;">
                                <?php foreach ($rel['items'] as $it): ?>
                                    <li style="display:flex; align-items:flex-start; gap:7px;">
                                        <span class="badge <?= e($it['badge']) ?>" style="flex-shrink:0; margin-top:2px; font-size:10.5px;"><?= e($it['type']) ?></span>
                                        <span><?= format_changelog_inline_html($it['text']) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php render_public_footer(); ?>

