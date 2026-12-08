<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$teacher = require_teacher('../');
$pdo     = db();
$now     = date('Y-m-d H:i:s');
$tCode   = (string)$teacher['teacher_code'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('announcements.php');
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create') {
        $title   = trim((string)($_POST['title'] ?? ''));
        $content = trim((string)($_POST['content'] ?? ''));
        $level   = trim((string)($_POST['target_level'] ?? ''));
        $room    = trim((string)($_POST['target_room'] ?? ''));
        $pinned  = !empty($_POST['is_pinned']) ? 1 : 0;

        if ($title === '' || $content === '') {
            set_flash('error', 'กรุณากรอกหัวข้อและรายละเอียดประกาศให้ครบถ้วน');
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO announcements (title, content, author_role, author_code, author_name, target_audience, target_level, target_room, is_pinned, is_active, created_at)
                VALUES (:t, :c, :ar, :ac, :an, :aud, :lv, :rm, :pin, 1, :dt)
            ');
            $stmt->execute([
                ':t'   => $title,
                ':c'   => $content,
                ':ar'  => 'teacher',
                ':ac'  => $tCode,
                ':an'  => (string)$teacher['full_name'],
                ':aud' => 'students',
                ':lv'  => $level,
                ':rm'  => $room,
                ':pin' => $pinned,
                ':dt'  => $now,
            ]);
            set_flash('success', 'ส่งประกาศแจ้งเตือนถึงนักเรียนเรียบร้อยแล้ว');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM announcements WHERE id = :id AND author_role = 'teacher' AND author_code = :tc")
                ->execute([':id' => $id, ':tc' => $tCode]);
            set_flash('success', 'ลบประกาศเรียบร้อยแล้ว');
        }
    }

    redirect('announcements.php');
}

// ประกาศจากฝ่ายวิชาการถึงครู
$adminNews = $pdo->query("
    SELECT * FROM announcements
    WHERE is_active = 1 AND author_role = 'admin' AND target_audience IN ('all', 'teachers')
    ORDER BY is_pinned DESC, id DESC LIMIT 15
")->fetchAll();

// ประกาศของครูคนนี้ที่ส่งถึงนักเรียน
$myStmt = $pdo->prepare("SELECT * FROM announcements WHERE author_role = 'teacher' AND author_code = :tc ORDER BY is_pinned DESC, id DESC LIMIT 50");
$myStmt->execute([':tc' => $tCode]);
$myNews = $myStmt->fetchAll();

$levels = standard_class_levels();

render_teacher_layout_start('ประกาศข่าวสารถึงนักเรียน', 'announcements');
?>

<?php if (!empty($adminNews)): ?>
<div class="card" style="margin-bottom:20px; border-left:4px solid var(--primary);">
    <div class="card-header">
        <h2><?= svg_icon('bell', 18) ?> ประกาศจากฝ่ายวิชาการถึงครูผู้สอน (<?= count($adminNews) ?> รายการ)</h2>
    </div>
    <div class="card-body" style="padding:12px 18px; display:flex; flex-direction:column; gap:10px;">
        <?php foreach ($adminNews as $an): ?>
            <div style="padding:10px 14px; background:var(--surface-soft); border:1px solid var(--border); border-radius:6px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                    <strong style="color:var(--primary); font-size:15px;">
                        <?= (int)$an['is_pinned'] === 1 ? '[ปักหมุด] ' : '' ?><?= e($an['title']) ?>
                    </strong>
                    <span style="font-size:12px; color:var(--text-muted);"><?= e(format_thai_datetime($an['created_at'])) ?></span>
                </div>
                <div style="font-size:13.5px; color:var(--text); line-height:1.6;"><?= nl2br(e($an['content'])) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="form-grid-2" style="align-items:start; grid-template-columns: minmax(320px, 410px) 1fr;">
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('megaphone', 18) ?> ส่งประกาศแจ้งเตือนถึงนักเรียน</h2>
        </div>
        <div class="card-body">
            <form method="post" action="announcements.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="form-group">
                    <label class="form-label">หัวข้อประกาศ *</label>
                    <input type="text" name="title" class="form-control" required placeholder="เช่น แจ้งนัดสอบเก็บคะแนน / ส่งชิ้นงานสัปดาห์หน้า">
                </div>

                <div class="form-group">
                    <label class="form-label">รายละเอียด *</label>
                    <textarea name="content" class="form-control" rows="5" required placeholder="พิมพ์รายละเอียดงาน กำหนดส่ง หรือแนวข้อสอบที่ต้องการแจ้งนักเรียน..."></textarea>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ระดับชั้นที่ต้องการแจ้ง</label>
                        <select name="target_level" class="form-control">
                            <option value="">ทุกระดับชั้น</option>
                            <?php foreach ($levels as $lv): ?>
                                <option value="<?= e($lv) ?>"><?= e($lv) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ห้อง (ว่าง = ทุกห้อง)</label>
                        <input type="text" name="target_room" class="form-control" placeholder="เช่น 1 หรือ 2">
                    </div>
                </div>

                <label class="checkbox-row" style="margin-bottom:14px;">
                    <input type="checkbox" name="is_pinned" value="1">
                    <span>ปักหมุดไว้ด้านบนสุดในหน้านักเรียน</span>
                </label>

                <button type="submit" class="btn btn-success btn-block">
                    <?= svg_icon('megaphone', 16) ?> ส่งประกาศถึงนักเรียน
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('list', 18) ?> ประกาศของคุณที่ส่งถึงนักเรียนแล้ว (<?= count($myNews) ?> รายการ)</h2>
        </div>
        <div class="card-body" style="padding:14px 18px;">
            <?php if (empty($myNews)): ?>
                <div style="text-align:center; padding:38px 16px; color:var(--text-muted);">คุณยังไม่ได้สร้างประกาศถึงนักเรียน</div>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:12px;">
                    <?php foreach ($myNews as $mn): ?>
                        <div style="border:1px solid var(--border); border-left:4px solid var(--success); border-radius:8px; padding:12px 15px;">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                                <div>
                                    <span class="badge badge-fair" style="margin-bottom:4px;">
                                        เป้าหมาย: <?= $mn['target_level'] !== '' ? e($mn['target_level']) . ($mn['target_room'] !== '' ? '/' . e($mn['target_room']) : ' (ทุกห้อง)') : 'นักเรียนทุกระดับชั้น' ?>
                                    </span>
                                    <h3 style="margin:2px 0 4px; font-size:15px; color:var(--primary);"><?= e($mn['title']) ?></h3>
                                </div>
                                <form method="post" action="announcements.php" onsubmit="return confirm('ยืนยันลบประกาศนี้?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$mn['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 13) ?></button>
                                </form>
                            </div>
                            <p style="margin:4px 0 6px; font-size:13.5px; line-height:1.6;"><?= nl2br(e($mn['content'])) ?></p>
                            <div style="font-size:12px; color:var(--text-muted);"><?= e(format_thai_datetime($mn['created_at'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_teacher_layout_end(); ?>

