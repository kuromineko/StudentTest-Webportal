<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('../');

$pdo   = db();
$admin = current_admin();
$now   = date('Y-m-d H:i:s');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF Token หมดอายุ)');
        redirect('announcements.php');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $title    = trim((string)($_POST['title'] ?? ''));
        $content  = trim((string)($_POST['content'] ?? ''));
        $audience = (string)($_POST['target_audience'] ?? 'all');
        if (!in_array($audience, ['all', 'students', 'teachers'], true)) $audience = 'all';
        $level    = trim((string)($_POST['target_level'] ?? ''));
        $room     = trim((string)($_POST['target_room'] ?? ''));
        $pinned   = !empty($_POST['is_pinned']) ? 1 : 0;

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
                ':ar'  => 'admin',
                ':ac'  => (string)($admin['username'] ?? 'admin'),
                ':an'  => (string)($admin['full_name'] ?? 'ฝ่ายวิชาการ'),
                ':aud' => $audience,
                ':lv'  => $level,
                ':rm'  => $room,
                ':pin' => $pinned,
                ':dt'  => $now,
            ]);
            set_flash('success', 'เผยแพร่ประกาศข่าวสารเรียบร้อยแล้ว');
        }
    } elseif ($action === 'toggle_pin') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('UPDATE announcements SET is_pinned = CASE WHEN is_pinned = 1 THEN 0 ELSE 1 END WHERE id = :id')->execute([':id' => $id]);
            set_flash('success', 'อัปเดตสถานะปักหมุดเรียบร้อยแล้ว');
        }
    } elseif ($action === 'toggle_active') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('UPDATE announcements SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = :id')->execute([':id' => $id]);
            set_flash('success', 'อัปเดตสถานะการแสดงประกาศแล้ว');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('DELETE FROM announcements WHERE id = :id')->execute([':id' => $id]);
            set_flash('success', 'ลบประกาศเรียบร้อยแล้ว');
        }
    }

    redirect('announcements.php');
}

$rows = $pdo->query('SELECT * FROM announcements ORDER BY is_pinned DESC, id DESC LIMIT 100')->fetchAll();
$levels = standard_class_levels();
$audLabels = ['all' => 'ทุกคน (นักเรียนและครู)', 'students' => 'เฉพาะนักเรียน', 'teachers' => 'เฉพาะครูผู้สอน'];

render_admin_layout_start('ประกาศข่าวสารและแจ้งเตือน', 'announcements');
?>

<div class="form-grid-2" style="align-items:start; grid-template-columns: minmax(320px, 410px) 1fr;">
    <!-- ฝั่งซ้าย: ฟอร์มสร้างประกาศใหม่ -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('megaphone', 18) ?> สร้างประกาศข่าวสารใหม่ (ฝ่ายวิชาการ)</h2>
        </div>
        <div class="card-body">
            <form method="post" action="announcements.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="form-group">
                    <label class="form-label">หัวข้อประกาศ *</label>
                    <input type="text" name="title" class="form-control" required placeholder="เช่น กำหนดการสอบกลางภาค ภาคเรียนที่ 1/2569">
                </div>

                <div class="form-group">
                    <label class="form-label">รายละเอียดประกาศ *</label>
                    <textarea name="content" class="form-control" rows="5" required placeholder="พิมพ์ข้อความแจ้งเตือนหรือรายละเอียดที่ต้องการสื่อสาร..."></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">กลุ่มเป้าหมายที่มองเห็นประกาศ</label>
                    <select name="target_audience" class="form-control">
                        <option value="all">ทุกคน (ทั้งนักเรียนและครูผู้สอน)</option>
                        <option value="students">เฉพาะนักเรียน (แสดงหลัง Login นักเรียน)</option>
                        <option value="teachers">เฉพาะครูผู้สอน (แสดงในระบบครูผู้สอน)</option>
                    </select>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">ระบุระดับชั้น (ถ้าเฉพาะชั้น)</label>
                        <select name="target_level" class="form-control">
                            <option value="">ทุกระดับชั้น</option>
                            <?php foreach ($levels as $lv): ?>
                                <option value="<?= e($lv) ?>"><?= e($lv) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ระบุห้อง (ถ้าเฉพาะห้อง)</label>
                        <input type="text" name="target_room" class="form-control" placeholder="ว่าง = ทุกห้อง">
                    </div>
                </div>

                <label class="checkbox-row" style="margin-bottom:16px;">
                    <input type="checkbox" name="is_pinned" value="1">
                    <span><strong>ปักหมุดไว้ด้านบนสุด</strong> (สำหรับประกาศสำคัญเร่งด่วน)</span>
                </label>

                <button type="submit" class="btn btn-primary btn-block">
                    <?= svg_icon('megaphone', 16) ?> เผยแพร่ประกาศทันที
                </button>
            </form>
        </div>
    </div>

    <!-- ฝั่งขวา: รายการประกาศทั้งหมด -->
    <div class="card">
        <div class="card-header">
            <h2><?= svg_icon('bell', 18) ?> รายการประกาศทั้งหมด (<?= count($rows) ?> รายการ)</h2>
        </div>
        <div class="card-body" style="padding:14px 18px;">
            <?php if (empty($rows)): ?>
                <div style="text-align:center; padding:40px 16px; color:var(--text-muted);">ยังไม่มีประกาศข่าวสารในระบบ</div>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:12px;">
                    <?php foreach ($rows as $r): ?>
                        <div style="border:1px solid var(--border); border-left:4px solid <?= (int)$r['is_pinned'] === 1 ? 'var(--accent)' : ($r['author_role'] === 'admin' ? 'var(--primary)' : 'var(--success)') ?>; border-radius:8px; padding:14px 16px; background:<?= (int)$r['is_active'] === 1 ? '#fff' : '#F8FAFC' ?>; opacity:<?= (int)$r['is_active'] === 1 ? '1' : '0.65' ?>;">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px; flex-wrap:wrap; margin-bottom:6px;">
                                <div>
                                    <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:4px;">
                                        <?php if ((int)$r['is_pinned'] === 1): ?>
                                            <span class="badge badge-pass">ปักหมุด</span>
                                        <?php endif; ?>
                                        <span class="badge <?= $r['author_role'] === 'admin' ? 'badge-good' : 'badge-published' ?>">
                                            <?= $r['author_role'] === 'admin' ? 'ฝ่ายวิชาการ' : 'ครูผู้สอน' ?>: <?= e($r['author_name']) ?>
                                        </span>
                                        <span class="badge badge-draft">
                                            <?= e($audLabels[$r['target_audience']] ?? 'ทุกคน') ?>
                                            <?= $r['target_level'] !== '' ? (' · ' . e($r['target_level']) . ($r['target_room'] !== '' ? '/' . e($r['target_room']) : '')) : '' ?>
                                        </span>
                                        <?php if ((int)$r['is_active'] !== 1): ?>
                                            <span class="badge badge-improve">ซ่อนอยู่</span>
                                        <?php endif; ?>
                                    </div>
                                    <h3 style="margin:0; font-size:15.5px; color:var(--primary);"><?= e($r['title']) ?></h3>
                                </div>
                                <div style="display:flex; gap:5px;">
                                    <form method="post" action="announcements.php" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_pin">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm"><?= (int)$r['is_pinned'] === 1 ? 'เลิกปักหมุด' : 'ปักหมุด' ?></button>
                                    </form>
                                    <form method="post" action="announcements.php" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm"><?= (int)$r['is_active'] === 1 ? 'ซ่อน' : 'แสดง' ?></button>
                                    </form>
                                    <form method="post" action="announcements.php" style="display:inline;" onsubmit="return confirm('ยืนยันลบประกาศนี้?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm"><?= svg_icon('trash', 13) ?></button>
                                    </form>
                                </div>
                            </div>
                            <p style="margin:4px 0 6px; font-size:14px; line-height:1.6; color:var(--text);"><?= nl2br(e($r['content'])) ?></p>
                            <div style="font-size:12px; color:var(--text-muted);"><?= svg_icon('clock', 12) ?> เผยแพร่เมื่อ <?= e(format_thai_datetime($r['created_at'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_admin_layout_end(); ?>

