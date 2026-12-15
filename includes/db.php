<?php
/**
 * StudentTest Web Portal - SQLite Database Layer (Zero-config Shared Hosting)
 */

declare(strict_types=1);

function portal_db_path(): string
{
    return ST_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'portal.sqlite';
}

function default_portal_settings(): array
{
    return [
        // ทั่วไป & ข้อมูลสถานศึกษา
        'school_id'                 => '',
        'school_name'               => 'โรงเรียนตัวอย่างวิทยาคม',
        'school_type'               => 'สังกัดสำนักงานคณะกรรมการการศึกษาขั้นพื้นฐาน (สพฐ.)',
        'school_address'            => 'กลุ่มบริหารงานวิชาการ งานวัดผลและประเมินผลการศึกษา',
        'school_phone'              => '',
        'school_email'              => '',
        'school_website'            => '',
        'school_logo'               => '',

        // ธีมสี (ค่าเริ่มต้นสไตล์ OBEC Navy & Gold)
        'theme_primary'             => '#1B3B6F',
        'theme_secondary'           => '#24569A',
        'theme_accent'              => '#C9A227',

        // รูปแบบการเข้าสู่ระบบของนักเรียน
        // citizen_full = รหัสนักเรียน + เลขบัตร ปชช. 13 หลัก
        // citizen_last4 = รหัสนักเรียน + เลขท้ายบัตร ปชช. 4 หลัก
        // student_id_only = รหัสนักเรียนอย่างเดียว
        'student_login_mode'        => 'citizen_full',

        // หน้าแรก (Home Page)
        'home_badge'                => 'ระบบประกาศผลสอบออนไลน์มาตรฐานสถานศึกษา',
        'home_title'                => 'ตรวจสอบผลการสอบออนไลน์',
        'home_subtitle'             => 'บริการตรวจสอบคะแนนสอบและติดตามประวัติผลการเรียนย้อนหลังสำหรับนักเรียนและผู้ปกครอง สะดวก รวดเร็ว ปลอดภัย ตลอด 24 ชั่วโมง',
        'home_banner_image'         => '',
        'home_announcement_enabled' => '1',
        'home_announcement_title'   => 'ประกาศจากกลุ่มบริหารงานวิชาการ',
        'home_announcement_body'    => "นักเรียนสามารถเข้าสู่ระบบเพื่อตรวจสอบผลคะแนนสอบและดูประวัติย้อนหลังได้ทันที\nหากพบข้อมูลชื่อ-สกุล หรือคะแนนสอบไม่ถูกต้อง กรุณาติดต่อครูประจำวิชาหรือห้องวิชาการภายใน 7 วันหลังประกาศผล",
        'home_show_stats'           => '1',
        'footer_text'               => 'ระบบตรวจสอบผลการสอบออนไลน์ พัฒนาร่วมกับ StudentTest Open Source โดย kuromineko_dev',

        // หน้า Login นักเรียน
        'login_title'               => 'เข้าสู่ระบบตรวจสอบผลสอบ',
        'login_subtitle'            => 'กรอกข้อมูลประจำตัวนักเรียนเพื่อเข้าดูคะแนนสอบและประวัติผลสอบย้อนหลังทุกภาคเรียน',
        'login_help_text'           => 'หากไม่ทราบรหัสนักเรียนหรือเข้าสู่ระบบไม่ได้ กรุณาติดต่อครูที่ปรึกษาหรือห้องกลุ่มบริหารงานวิชาการ',
        'login_banner_image'        => '',

        // หน้าภายในของนักเรียน (Student Dashboard)
        'portal_welcome_text'       => 'สรุปผลคะแนนสอบและสถิติการวัดผลประจำภาคเรียน',
        'portal_show_class_avg'     => '1',
        'portal_show_chart'         => '1',
        'portal_show_history'       => '1',
        'portal_allow_print'        => '1',
        'portal_footer_note'        => 'เอกสารฉบับนี้จัดพิมพ์จากระบบตรวจสอบผลการสอบออนไลน์ สามารถตรวจสอบความถูกต้องผ่านการสแกน QR Code หรือ URL ด้านล่าง',

        // ระบบประเมินครูผู้สอนก่อนดูคะแนนแต่ละวิชา
        'require_teacher_eval'      => '1',
        'eval_q1'                   => 'ความรอบรู้ในเนื้อหาวิชาและการเตรียมการสอน',
        'eval_q2'                   => 'ความชัดเจนในการอธิบายและถ่ายทอดความรู้',
        'eval_q3'                   => 'การใช้สื่อการสอน กิจกรรม และตัวอย่างประกอบที่เข้าใจง่าย',
        'eval_q4'                   => 'ความยุติธรรมในการวัดผลและการให้คำแนะนำช่วยเหลือ',
        'eval_q5'                   => 'ความตรงต่อเวลา ความเอาใจใส่ และความเหมาะสมโดยรวม',

        // ฟอร์มรายงานผลการสอบทางการ A4 และการตรวจสอบเอกสาร
        'report_title'              => 'ใบรายงานผลการสอบวัดผลสัมฤทธิ์ทางการเรียน',
        'report_doc_prefix'         => 'วผ.',
        'report_signer_name'        => '',
        'report_signer_title'       => 'หัวหน้ากลุ่มบริหารงานวิชาการ',
        'report_director_name'      => '',
        'report_director_title'     => 'ผู้อำนวยการสถานศึกษา',
        'portal_public_url'         => '',
        'network_labels'            => '',

        // ระบบกิจการนักเรียน / ฝ่ายปกครอง และเกณฑ์คะแนนความประพฤติ (ปรับชื่อฝ่ายและเกณฑ์ได้อิสระ)
        'student_affairs_dept_name'   => 'ฝ่ายกิจการนักเรียน',
        'student_affairs_head_name'   => '',
        'letter_default_emblem'       => 'garuda',
        'letter_doc_prefix'           => 'ศธ 04000/',
        'conduct_base_score'          => '100',
        'conduct_warn_threshold'      => '80',
        'conduct_summon_threshold'    => '70',
        'conduct_probation_threshold' => '60',
        'conduct_count_subject_att'   => '1',
        'conduct_deduct_present'      => '0',
        'conduct_deduct_late'         => '-1',
        'conduct_deduct_sick'         => '0',
        'conduct_deduct_leave'        => '0',
        'conduct_deduct_absent'       => '-2',
        'conduct_deduct_truant'       => '-5',

        // ความปลอดภัยขั้นสูง (v2.12.0 Security Hardening)
        'security_trust_proxy'        => '0',
        'security_session_timeout_min'=> '60',
    ];
}

function db(bool $closeConnection = false): ?PDO
{
    static $pdo = null;
    if ($closeConnection) {
        $pdo = null;
        return null;
    }
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!extension_loaded('pdo_sqlite')) {
        http_response_code(500);
        exit('ข้อผิดพลาด: เซิร์ฟเวอร์นี้ยังไม่ได้เปิดใช้งาน PHP extension "pdo_sqlite" กรุณาเปิดใช้งานในแผงควบคุม Hosting (cPanel / DirectAdmin)');
    }

    $dataDir = ST_ROOT . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0755, true);
    }

    $pdo = new PDO('sqlite:' . portal_db_path(), null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    // High-concurrency SQLite tuning for school-wide traffic
    $pdo->exec('PRAGMA busy_timeout = 10000;');
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA synchronous = NORMAL;');
    $pdo->exec('PRAGMA temp_store = MEMORY;');
    $pdo->exec('PRAGMA cache_size = -16000;');
    $pdo->exec('PRAGMA foreign_keys = ON;');

    // Run schema migration ONLY when schema version changes (avoids write-locks on every read request!)
    $targetVersion = 14;
    $curVersion = (int)$pdo->query('PRAGMA user_version;')->fetchColumn();
    if ($curVersion < $targetVersion) {
        init_portal_schema($pdo);
        $pdo->exec('PRAGMA user_version = ' . $targetVersion . ';');
    }

    return $pdo;
}

function db_close(): void
{
    db(true);
    gc_collect_cycles();
}

function init_portal_schema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            setting_key TEXT PRIMARY KEY,
            setting_value TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            full_name TEXT NOT NULL DEFAULT 'ผู้ดูแลระบบ ฝ่ายวิชาการ',
            role TEXT NOT NULL DEFAULT 'SchoolAdmin',
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS exam_projects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            source_project_id INTEGER NOT NULL DEFAULT 0,
            project_name TEXT NOT NULL,
            academic_year TEXT NOT NULL,
            semester TEXT NOT NULL,
            is_published INTEGER NOT NULL DEFAULT 1,
            imported_at TEXT NOT NULL,
            UNIQUE(project_name, academic_year, semester)
        );

        CREATE TABLE IF NOT EXISTS students (
            student_id TEXT PRIMARY KEY,
            citizen_hash TEXT NOT NULL DEFAULT '',
            citizen_last4_hash TEXT NOT NULL DEFAULT '',
            student_name TEXT NOT NULL,
            level TEXT NOT NULL DEFAULT '',
            room TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS exam_subjects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            portal_project_id INTEGER NOT NULL,
            subject_code TEXT NOT NULL,
            subject_name TEXT NOT NULL,
            class_level TEXT NOT NULL,
            teacher_name TEXT NOT NULL DEFAULT '',
            total_questions INTEGER NOT NULL DEFAULT 0,
            UNIQUE(portal_project_id, subject_code, class_level),
            FOREIGN KEY (portal_project_id) REFERENCES exam_projects(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS exam_results (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            portal_project_id INTEGER NOT NULL,
            subject_code TEXT NOT NULL,
            student_id TEXT NOT NULL,
            student_level TEXT NOT NULL DEFAULT '',
            student_room TEXT NOT NULL DEFAULT '',
            score REAL NOT NULL,
            total_questions INTEGER NOT NULL DEFAULT 0,
            imported_at TEXT NOT NULL,
            UNIQUE(portal_project_id, subject_code, student_id),
            FOREIGN KEY (portal_project_id) REFERENCES exam_projects(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_results_student ON exam_results(student_id);
        CREATE INDEX IF NOT EXISTS idx_results_project_subject ON exam_results(portal_project_id, subject_code);

        CREATE TABLE IF NOT EXISTS import_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            file_name TEXT NOT NULL,
            imported_by TEXT NOT NULL,
            projects_count INTEGER NOT NULL DEFAULT 0,
            subjects_count INTEGER NOT NULL DEFAULT 0,
            students_count INTEGER NOT NULL DEFAULT 0,
            results_count INTEGER NOT NULL DEFAULT 0,
            imported_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS teacher_evaluations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            portal_project_id INTEGER NOT NULL,
            subject_code TEXT NOT NULL,
            subject_name TEXT NOT NULL DEFAULT '',
            teacher_name TEXT NOT NULL DEFAULT '',
            student_id TEXT NOT NULL,
            q1 INTEGER NOT NULL,
            q2 INTEGER NOT NULL,
            q3 INTEGER NOT NULL,
            q4 INTEGER NOT NULL,
            q5 INTEGER NOT NULL,
            avg_score REAL NOT NULL,
            comment TEXT NOT NULL DEFAULT '',
            submitted_ip TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            UNIQUE(portal_project_id, subject_code, student_id),
            FOREIGN KEY (portal_project_id) REFERENCES exam_projects(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_eval_project_subject ON teacher_evaluations(portal_project_id, subject_code);
        CREATE INDEX IF NOT EXISTS idx_eval_student ON teacher_evaluations(student_id);

        CREATE TABLE IF NOT EXISTS subject_groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            group_code TEXT NOT NULL UNIQUE,
            group_name TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS subjects (
            subject_code TEXT PRIMARY KEY,
            subject_name TEXT NOT NULL,
            class_level TEXT NOT NULL DEFAULT '',
            group_id INTEGER NOT NULL DEFAULT 0,
            subject_type TEXT NOT NULL DEFAULT 'พื้นฐาน',
            credits REAL NOT NULL DEFAULT 1.0,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS course_registrations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            semester TEXT NOT NULL DEFAULT '1',
            academic_year TEXT NOT NULL DEFAULT '',
            class_level TEXT NOT NULL,
            room TEXT NOT NULL DEFAULT '',
            subject_code TEXT NOT NULL,
            subject_name TEXT NOT NULL DEFAULT '',
            group_id INTEGER NOT NULL DEFAULT 0,
            group_name TEXT NOT NULL DEFAULT '',
            subject_type TEXT NOT NULL DEFAULT 'พื้นฐาน',
            credits REAL NOT NULL DEFAULT 1.0,
            teacher_code TEXT NOT NULL DEFAULT '',
            teacher_name TEXT NOT NULL DEFAULT '',
            classroom TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            UNIQUE(semester, academic_year, class_level, room, subject_code)
        );

        CREATE INDEX IF NOT EXISTS idx_creg_class ON course_registrations(semester, academic_year, class_level, room);
        CREATE INDEX IF NOT EXISTS idx_creg_teacher ON course_registrations(semester, academic_year, teacher_code);

        CREATE TABLE IF NOT EXISTS teachers (
            teacher_code TEXT PRIMARY KEY,
            first_name TEXT NOT NULL,
            last_name TEXT NOT NULL DEFAULT '',
            password_hash TEXT NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS questions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            subject_code TEXT NOT NULL,
            question_no INTEGER NOT NULL DEFAULT 1,
            question_text TEXT NOT NULL,
            choice1 TEXT NOT NULL,
            choice2 TEXT NOT NULL,
            choice3 TEXT NOT NULL,
            choice4 TEXT NOT NULL,
            correct_answer INTEGER NOT NULL DEFAULT 1,
            image_file TEXT NOT NULL DEFAULT '',
            created_by TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_questions_subject ON questions(subject_code, question_no);

        CREATE TABLE IF NOT EXISTS answer_keys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            portal_project_id INTEGER NOT NULL DEFAULT 0,
            subject_code TEXT NOT NULL,
            class_level TEXT NOT NULL DEFAULT '',
            test_set INTEGER NOT NULL DEFAULT 1,
            answers_csv TEXT NOT NULL DEFAULT '',
            question_order_json TEXT NOT NULL DEFAULT '[]',
            total_questions INTEGER NOT NULL DEFAULT 0,
            created_by TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL,
            UNIQUE(portal_project_id, subject_code, class_level, test_set)
        );

        CREATE TABLE IF NOT EXISTS exam_schedules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            portal_project_id INTEGER NOT NULL,
            exam_date TEXT NOT NULL,
            start_time TEXT NOT NULL DEFAULT '08:30',
            end_time TEXT NOT NULL DEFAULT '09:30',
            class_level TEXT NOT NULL DEFAULT '',
            subject_code TEXT NOT NULL DEFAULT '',
            subject_name TEXT NOT NULL DEFAULT '',
            exam_room TEXT NOT NULL DEFAULT '',
            proctor_name TEXT NOT NULL DEFAULT '',
            note TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            FOREIGN KEY (portal_project_id) REFERENCES exam_projects(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_schedules_date ON exam_schedules(exam_date, start_time);
        CREATE INDEX IF NOT EXISTS idx_schedules_project ON exam_schedules(portal_project_id, class_level);

        CREATE TABLE IF NOT EXISTS announcements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            content TEXT NOT NULL,
            author_role TEXT NOT NULL DEFAULT 'admin',
            author_code TEXT NOT NULL DEFAULT '',
            author_name TEXT NOT NULL DEFAULT '',
            target_audience TEXT NOT NULL DEFAULT 'all',
            target_level TEXT NOT NULL DEFAULT '',
            target_room TEXT NOT NULL DEFAULT '',
            is_pinned INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_announcements_active ON announcements(is_active, is_pinned, created_at);

        CREATE TABLE IF NOT EXISTS class_timetables (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            semester TEXT NOT NULL DEFAULT '1',
            academic_year TEXT NOT NULL DEFAULT '',
            day_of_week INTEGER NOT NULL,
            period_no INTEGER NOT NULL,
            start_time TEXT NOT NULL DEFAULT '',
            end_time TEXT NOT NULL DEFAULT '',
            class_level TEXT NOT NULL,
            room TEXT NOT NULL DEFAULT '',
            subject_code TEXT NOT NULL DEFAULT '',
            subject_name TEXT NOT NULL DEFAULT '',
            teacher_code TEXT NOT NULL DEFAULT '',
            teacher_name TEXT NOT NULL DEFAULT '',
            classroom TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            UNIQUE(semester, academic_year, day_of_week, period_no, class_level, room)
        );

        CREATE INDEX IF NOT EXISTS idx_timetable_class ON class_timetables(semester, academic_year, class_level, room);
        CREATE INDEX IF NOT EXISTS idx_timetable_teacher ON class_timetables(semester, academic_year, teacher_code);

        CREATE TABLE IF NOT EXISTS attendance_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            subject_code TEXT NOT NULL,
            class_level TEXT NOT NULL DEFAULT '',
            room TEXT NOT NULL DEFAULT '',
            attend_date TEXT NOT NULL,
            period_no INTEGER NOT NULL DEFAULT 1,
            student_id TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'present',
            note TEXT NOT NULL DEFAULT '',
            recorded_by TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL,
            UNIQUE(subject_code, attend_date, period_no, student_id)
        );

        CREATE INDEX IF NOT EXISTS idx_attendance_subj_date ON attendance_records(subject_code, class_level, attend_date);
        CREATE INDEX IF NOT EXISTS idx_attendance_student ON attendance_records(student_id, attend_date);

        CREATE TABLE IF NOT EXISTS grade_structures (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            semester TEXT NOT NULL DEFAULT '1',
            academic_year TEXT NOT NULL DEFAULT '',
            subject_code TEXT NOT NULL,
            subject_name TEXT NOT NULL DEFAULT '',
            class_level TEXT NOT NULL DEFAULT '',
            teacher_code TEXT NOT NULL DEFAULT '',
            teacher_name TEXT NOT NULL DEFAULT '',
            credits REAL NOT NULL DEFAULT 1.0,
            w_collect1 REAL NOT NULL DEFAULT 20,
            w_midterm REAL NOT NULL DEFAULT 20,
            w_collect2 REAL NOT NULL DEFAULT 30,
            w_final REAL NOT NULL DEFAULT 30,
            label_c1 TEXT NOT NULL DEFAULT 'เก็บก่อนกลางภาค',
            label_mid TEXT NOT NULL DEFAULT 'สอบกลางภาค',
            label_c2 TEXT NOT NULL DEFAULT 'เก็บหลังกลางภาค',
            label_fin TEXT NOT NULL DEFAULT 'สอบปลายภาค',
            is_published INTEGER NOT NULL DEFAULT 0,
            updated_at TEXT NOT NULL,
            UNIQUE(semester, academic_year, subject_code, class_level)
        );

        CREATE TABLE IF NOT EXISTS grade_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            structure_id INTEGER NOT NULL,
            student_id TEXT NOT NULL,
            s_collect1 REAL NOT NULL DEFAULT 0,
            s_midterm REAL NOT NULL DEFAULT 0,
            s_collect2 REAL NOT NULL DEFAULT 0,
            s_final REAL NOT NULL DEFAULT 0,
            total_score REAL NOT NULL DEFAULT 0,
            grade_code TEXT NOT NULL DEFAULT '0',
            special_status TEXT NOT NULL DEFAULT '',
            note TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL,
            UNIQUE(structure_id, student_id),
            FOREIGN KEY (structure_id) REFERENCES grade_structures(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_grade_records_student ON grade_records(student_id);

        CREATE TABLE IF NOT EXISTS grade_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            structure_id INTEGER NOT NULL,
            slot_key TEXT NOT NULL DEFAULT 'collect1',
            title TEXT NOT NULL,
            max_score REAL NOT NULL DEFAULT 10,
            source_project_id INTEGER NOT NULL DEFAULT 0,
            show_to_student INTEGER NOT NULL DEFAULT 1,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            FOREIGN KEY (structure_id) REFERENCES grade_structures(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS grade_item_scores (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            item_id INTEGER NOT NULL,
            student_id TEXT NOT NULL,
            raw_score REAL,
            note TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL,
            UNIQUE(item_id, student_id),
            FOREIGN KEY (item_id) REFERENCES grade_items(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_gitem_struct ON grade_items(structure_id, slot_key);
        CREATE INDEX IF NOT EXISTS idx_giscore_item ON grade_item_scores(item_id);
        CREATE INDEX IF NOT EXISTS idx_giscore_stu ON grade_item_scores(student_id);

        CREATE TABLE IF NOT EXISTS homeroom_advisors (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            semester TEXT NOT NULL DEFAULT '1',
            academic_year TEXT NOT NULL DEFAULT '',
            class_level TEXT NOT NULL,
            room TEXT NOT NULL DEFAULT '',
            teacher_code TEXT NOT NULL,
            teacher_name TEXT NOT NULL DEFAULT '',
            advisor_role TEXT NOT NULL DEFAULT 'ครูที่ปรึกษาหลัก',
            created_at TEXT NOT NULL,
            UNIQUE(semester, academic_year, class_level, room, teacher_code)
        );

        CREATE INDEX IF NOT EXISTS idx_homeroom_teacher ON homeroom_advisors(teacher_code);
        CREATE INDEX IF NOT EXISTS idx_homeroom_class ON homeroom_advisors(semester, academic_year, class_level, room);

        CREATE TABLE IF NOT EXISTS student_pp6_assessments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            semester TEXT NOT NULL DEFAULT '1',
            academic_year TEXT NOT NULL DEFAULT '',
            student_id TEXT NOT NULL,
            class_level TEXT NOT NULL DEFAULT '',
            room TEXT NOT NULL DEFAULT '',
            reading_level TEXT NOT NULL DEFAULT 'ดีเยี่ยม',
            char_level TEXT NOT NULL DEFAULT 'ดีเยี่ยม',
            act_guidance TEXT NOT NULL DEFAULT 'ผ่าน',
            act_club TEXT NOT NULL DEFAULT 'ผ่าน',
            act_social TEXT NOT NULL DEFAULT 'ผ่าน',
            advisor_comment TEXT NOT NULL DEFAULT '',
            recorded_by TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL,
            UNIQUE(semester, academic_year, student_id)
        );

        CREATE INDEX IF NOT EXISTS idx_pp6_stu ON student_pp6_assessments(student_id);
        CREATE INDEX IF NOT EXISTS idx_pp6_term_class ON student_pp6_assessments(semester, academic_year, class_level, room);

        CREATE TABLE IF NOT EXISTS homeroom_attendance (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            semester TEXT NOT NULL DEFAULT '1',
            academic_year TEXT NOT NULL DEFAULT '',
            class_level TEXT NOT NULL,
            room TEXT NOT NULL DEFAULT '',
            attend_date TEXT NOT NULL,
            session_type TEXT NOT NULL DEFAULT 'morning',
            student_id TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'present',
            note TEXT NOT NULL DEFAULT '',
            recorded_by TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL,
            UNIQUE(class_level, room, attend_date, session_type, student_id)
        );

        CREATE INDEX IF NOT EXISTS idx_hr_att_room_date ON homeroom_attendance(class_level, room, attend_date);
        CREATE INDEX IF NOT EXISTS idx_hr_att_student ON homeroom_attendance(student_id, attend_date);

        CREATE TABLE IF NOT EXISTS student_profiles (
            student_id TEXT PRIMARY KEY,
            nickname TEXT NOT NULL DEFAULT '',
            gender TEXT NOT NULL DEFAULT '',
            birth_date TEXT NOT NULL DEFAULT '',
            blood_type TEXT NOT NULL DEFAULT '',
            phone TEXT NOT NULL DEFAULT '',
            address TEXT NOT NULL DEFAULT '',
            parent_name TEXT NOT NULL DEFAULT '',
            parent_relation TEXT NOT NULL DEFAULT 'ผู้ปกครอง',
            parent_phone TEXT NOT NULL DEFAULT '',
            parent_occupation TEXT NOT NULL DEFAULT '',
            family_status TEXT NOT NULL DEFAULT '',
            household_income TEXT NOT NULL DEFAULT '',
            travel_method TEXT NOT NULL DEFAULT '',
            health_allergies TEXT NOT NULL DEFAULT '',
            special_talent TEXT NOT NULL DEFAULT '',
            care_tag TEXT NOT NULL DEFAULT 'normal',
            care_summary TEXT NOT NULL DEFAULT '',
            updated_by TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_stu_profiles_tag ON student_profiles(care_tag);

        CREATE TABLE IF NOT EXISTS student_care_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            semester TEXT NOT NULL DEFAULT '1',
            academic_year TEXT NOT NULL DEFAULT '',
            student_id TEXT NOT NULL,
            class_level TEXT NOT NULL DEFAULT '',
            room TEXT NOT NULL DEFAULT '',
            log_date TEXT NOT NULL,
            log_type TEXT NOT NULL DEFAULT 'counseling',
            severity TEXT NOT NULL DEFAULT 'info',
            behavior_points INTEGER NOT NULL DEFAULT 0,
            title TEXT NOT NULL,
            detail TEXT NOT NULL DEFAULT '',
            action_taken TEXT NOT NULL DEFAULT '',
            follow_up_status TEXT NOT NULL DEFAULT 'open',
            is_confidential INTEGER NOT NULL DEFAULT 0,
            recorded_by TEXT NOT NULL DEFAULT '',
            recorded_by_name TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_care_logs_stu ON student_care_logs(student_id, log_date DESC, id DESC);
        CREATE INDEX IF NOT EXISTS idx_care_logs_room ON student_care_logs(class_level, room, log_date DESC);

        CREATE TABLE IF NOT EXISTS student_home_visits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            semester TEXT NOT NULL DEFAULT '1',
            academic_year TEXT NOT NULL DEFAULT '',
            student_id TEXT NOT NULL,
            class_level TEXT NOT NULL DEFAULT '',
            room TEXT NOT NULL DEFAULT '',
            visit_date TEXT NOT NULL,
            visit_type TEXT NOT NULL DEFAULT 'onsite',
            met_person TEXT NOT NULL DEFAULT '',
            home_environment TEXT NOT NULL DEFAULT '',
            family_relationship TEXT NOT NULL DEFAULT '',
            student_duty TEXT NOT NULL DEFAULT '',
            economic_status TEXT NOT NULL DEFAULT 'พอใช้',
            risk_screening TEXT NOT NULL DEFAULT 'กลุ่มปกติ',
            needs_help TEXT NOT NULL DEFAULT '',
            summary_note TEXT NOT NULL DEFAULT '',
            photo_file TEXT NOT NULL DEFAULT '',
            visitor_name TEXT NOT NULL DEFAULT '',
            recorded_by TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_home_visits_stu ON student_home_visits(student_id, visit_date DESC, id DESC);
        CREATE INDEX IF NOT EXISTS idx_home_visits_term ON student_home_visits(semester, academic_year, class_level, room);

        CREATE TABLE IF NOT EXISTS student_affairs_staff (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            teacher_code TEXT NOT NULL UNIQUE,
            teacher_name TEXT NOT NULL DEFAULT '',
            role_title TEXT NOT NULL DEFAULT 'ครูประจำฝ่าย',
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS discipline_rules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            rule_code TEXT NOT NULL DEFAULT '',
            rule_type TEXT NOT NULL DEFAULT 'deduct',
            category TEXT NOT NULL DEFAULT 'วินัย/ความประพฤติ',
            title TEXT NOT NULL,
            points INTEGER NOT NULL DEFAULT -5,
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_disc_rules_type ON discipline_rules(rule_type, sort_order);

        CREATE TABLE IF NOT EXISTS security_rate_limits (
            scope TEXT NOT NULL,
            key_hash TEXT NOT NULL,
            attempts INTEGER NOT NULL DEFAULT 0,
            first_at INTEGER NOT NULL DEFAULT 0,
            locked_until INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (scope, key_hash)
        );

        CREATE INDEX IF NOT EXISTS idx_rate_limits_lock ON security_rate_limits(locked_until);

        CREATE TABLE IF NOT EXISTS promotion_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            academic_year TEXT NOT NULL DEFAULT '',
            moved_count INTEGER NOT NULL DEFAULT 0,
            graduated_count INTEGER NOT NULL DEFAULT 0,
            excluded_count INTEGER NOT NULL DEFAULT 0,
            summary_text TEXT NOT NULL DEFAULT '',
            backup_file TEXT NOT NULL DEFAULT '',
            performed_by TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS printed_documents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            doc_code TEXT NOT NULL UNIQUE,
            verify_token TEXT NOT NULL UNIQUE,
            portal_project_id INTEGER NOT NULL,
            student_id TEXT NOT NULL,
            student_name TEXT NOT NULL,
            student_level TEXT NOT NULL DEFAULT '',
            student_room TEXT NOT NULL DEFAULT '',
            snapshot_json TEXT NOT NULL,
            doc_hash TEXT NOT NULL,
            printed_ip TEXT NOT NULL,
            printed_network TEXT NOT NULL,
            printed_device TEXT NOT NULL DEFAULT '',
            printed_host TEXT NOT NULL DEFAULT '',
            printed_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_docs_student ON printed_documents(student_id);
        CREATE INDEX IF NOT EXISTS idx_docs_token ON printed_documents(verify_token);

        CREATE TABLE IF NOT EXISTS security_audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            actor_role TEXT NOT NULL DEFAULT 'system',
            actor_id TEXT NOT NULL DEFAULT '',
            actor_name TEXT NOT NULL DEFAULT '',
            action_code TEXT NOT NULL,
            target_info TEXT NOT NULL DEFAULT '',
            detail TEXT NOT NULL DEFAULT '',
            ip_address TEXT NOT NULL DEFAULT '',
            user_agent TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_audit_created ON security_audit_logs(created_at DESC, id DESC);
        CREATE INDEX IF NOT EXISTS idx_audit_action ON security_audit_logs(action_code, id DESC);
        CREATE INDEX IF NOT EXISTS idx_audit_actor ON security_audit_logs(actor_role, actor_id);

        CREATE INDEX IF NOT EXISTS idx_students_level_room ON students(level, room);
        CREATE INDEX IF NOT EXISTS idx_attendance_stu_status ON attendance_records(student_id, status);
        CREATE INDEX IF NOT EXISTS idx_hr_att_term_stu ON homeroom_attendance(semester, academic_year, student_id, status);
        CREATE INDEX IF NOT EXISTS idx_care_logs_term_stu ON student_care_logs(semester, academic_year, student_id);
        CREATE INDEX IF NOT EXISTS idx_care_logs_referred ON student_care_logs(follow_up_status, log_date DESC);
    ");

    // Ensure hash columns exist on previously created portal.sqlite files
    $stuCols = [];
    foreach ($pdo->query('PRAGMA table_info(students)')->fetchAll() as $col) {
        $stuCols[strtolower((string)$col['name'])] = true;
    }
    if (!isset($stuCols['citizen_hash'])) {
        $pdo->exec("ALTER TABLE students ADD COLUMN citizen_hash TEXT NOT NULL DEFAULT ''");
    }
    if (!isset($stuCols['citizen_last4_hash'])) {
        $pdo->exec("ALTER TABLE students ADD COLUMN citizen_last4_hash TEXT NOT NULL DEFAULT ''");
    }

    // Ensure project_scope ('central' | 'quiz') and owner_teacher_code exist on exam_projects for v2.6 independent teacher quizzes
    $epCols = [];
    foreach ($pdo->query('PRAGMA table_info(exam_projects)')->fetchAll() as $col) {
        $epCols[strtolower((string)$col['name'])] = true;
    }
    if (!isset($epCols['project_scope'])) {
        $pdo->exec("ALTER TABLE exam_projects ADD COLUMN project_scope TEXT NOT NULL DEFAULT 'central'");
        $pdo->exec("UPDATE exam_projects SET project_scope = 'quiz' WHERE project_name LIKE 'สอบย่อย%'");
    }
    if (!isset($epCols['owner_teacher_code'])) {
        $pdo->exec("ALTER TABLE exam_projects ADD COLUMN owner_teacher_code TEXT NOT NULL DEFAULT ''");
    }

    // Ensure teacher_code and v2.4 teacher-submission workflow columns exist on exam_subjects
    $esCols = [];
    foreach ($pdo->query('PRAGMA table_info(exam_subjects)')->fetchAll() as $col) {
        $esCols[strtolower((string)$col['name'])] = true;
    }
    if (!isset($esCols['teacher_code'])) {
        $pdo->exec("ALTER TABLE exam_subjects ADD COLUMN teacher_code TEXT NOT NULL DEFAULT ''");
    }
    $hadSubStatus = isset($esCols['submission_status']);
    if (!$hadSubStatus) {
        $pdo->exec("ALTER TABLE exam_subjects ADD COLUMN submission_status TEXT NOT NULL DEFAULT 'draft'");
        // Preserve existing pre-v2.4 admin-assigned/imported subjects as 'approved' so ongoing exams are unaffected
        $pdo->exec("UPDATE exam_subjects SET submission_status = 'approved' WHERE submission_status = 'draft'");
    }
    if (!isset($esCols['exam_duration'])) {
        $pdo->exec("ALTER TABLE exam_subjects ADD COLUMN exam_duration INTEGER NOT NULL DEFAULT 60");
    }
    if (!isset($esCols['teacher_note'])) {
        $pdo->exec("ALTER TABLE exam_subjects ADD COLUMN teacher_note TEXT NOT NULL DEFAULT ''");
    }
    if (!isset($esCols['submitted_at'])) {
        $pdo->exec("ALTER TABLE exam_subjects ADD COLUMN submitted_at TEXT NOT NULL DEFAULT ''");
    }
    if (!isset($esCols['reviewed_at'])) {
        $pdo->exec("ALTER TABLE exam_subjects ADD COLUMN reviewed_at TEXT NOT NULL DEFAULT ''");
    }
    if (!isset($esCols['review_note'])) {
        $pdo->exec("ALTER TABLE exam_subjects ADD COLUMN review_note TEXT NOT NULL DEFAULT ''");
    }
    if (!isset($esCols['created_by_role'])) {
        $pdo->exec("ALTER TABLE exam_subjects ADD COLUMN created_by_role TEXT NOT NULL DEFAULT 'admin'");
    }

    // Ensure subject_groups metadata columns exist on subjects table for v2.3+
    $subCols = [];
    foreach ($pdo->query('PRAGMA table_info(subjects)')->fetchAll() as $col) {
        $subCols[strtolower((string)$col['name'])] = true;
    }
    if (!isset($subCols['group_id'])) {
        $pdo->exec("ALTER TABLE subjects ADD COLUMN group_id INTEGER NOT NULL DEFAULT 0");
    }
    if (!isset($subCols['subject_type'])) {
        $pdo->exec("ALTER TABLE subjects ADD COLUMN subject_type TEXT NOT NULL DEFAULT 'พื้นฐาน'");
    }
    if (!isset($subCols['credits'])) {
        $pdo->exec("ALTER TABLE subjects ADD COLUMN credits REAL NOT NULL DEFAULT 1.0");
    }

    // Seed 8 official OBEC Learning Areas + Activities if subject_groups is empty
    $grpCount = (int)$pdo->query('SELECT COUNT(*) FROM subject_groups')->fetchColumn();
    if ($grpCount === 0) {
        $nowSeed = date('Y-m-d H:i:s');
        $defaultGroups = [
            ['01', 'ภาษาไทย', 1],
            ['02', 'คณิตศาสตร์', 2],
            ['03', 'วิทยาศาสตร์และเทคโนโลยี', 3],
            ['04', 'สังคมศึกษา ศาสนา และวัฒนธรรม', 4],
            ['05', 'สุขศึกษาและพลศึกษา', 5],
            ['06', 'ศิลปะ', 6],
            ['07', 'การงานอาชีพ', 7],
            ['08', 'ภาษาต่างประเทศ', 8],
            ['09', 'กิจกรรมพัฒนาผู้เรียน / อื่นๆ', 9],
        ];
        $insGrp = $pdo->prepare('INSERT OR IGNORE INTO subject_groups (group_code, group_name, sort_order, created_at) VALUES (:c, :n, :o, :t)');
        foreach ($defaultGroups as $dg) {
            $insGrp->execute([':c' => $dg[0], ':n' => $dg[1], ':o' => $dg[2], ':t' => $nowSeed]);
        }
    }

    // Auto-classify legacy subjects with group_id = 0 by standard Thai subject code prefix
    $unassignedSubs = $pdo->query("SELECT subject_code FROM subjects WHERE group_id = 0")->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($unassignedSubs)) {
        $codeToId = [];
        foreach ($pdo->query('SELECT id, group_code FROM subject_groups')->fetchAll() as $gr) {
            $codeToId[(string)$gr['group_code']] = (int)$gr['id'];
        }
        $updSub = $pdo->prepare('UPDATE subjects SET group_id = :gid WHERE subject_code = :sc');
        foreach ($unassignedSubs as $sc) {
            $gid = guess_subject_group_id_by_code((string)$sc, $codeToId);
            if ($gid > 0) {
                $updSub->execute([':gid' => $gid, ':sc' => (string)$sc]);
            }
        }
    }

    // Seed standard Thai school conduct rules if discipline_rules is empty
    $ruleCnt = (int)$pdo->query('SELECT COUNT(*) FROM discipline_rules')->fetchColumn();
    if ($ruleCnt === 0) {
        $nowRule = date('Y-m-d H:i:s');
        $defaultRules = [
            ['D01', 'deduct', 'เครื่องแต่งกาย/ทรงผม',    'แต่งกาย/ทรงผมผิดระเบียบสถานศึกษา',          -5,  1],
            ['D02', 'deduct', 'เวลาเรียน/วินัย',          'มาสายเกินกำหนด / ไม่เข้าแถวเคารพธงชาติ',    -5,  2],
            ['D03', 'deduct', 'เวลาเรียน/วินัย',          'หนีเรียน / ออกนอกบริเวณโรงเรียนโดยไม่ได้รับอนุญาต', -10, 3],
            ['D04', 'deduct', 'พฤติกรรม/มารยาท',         'ใช้เครื่องมือสื่อสารผิดระเบียบในเวลาเรียน',    -5,  4],
            ['D05', 'deduct', 'พฤติกรรม/มารยาท',         'พูดจาไม่สุภาพ / ก้าวร้าว / ไม่เคารพครูอาจารย์', -10, 5],
            ['D06', 'deduct', 'พฤติกรรมร้ายแรง',          'ทะเลาะวิวาท / ทำลายทรัพย์สินของโรงเรียน',     -20, 6],
            ['B01', 'bonus',  'จิตอาสา/ความดี',           'ปฏิบัติงานจิตอาสา / ช่วยเหลือกิจกรรมโรงเรียน', 5,   7],
            ['B02', 'bonus',  'จิตอาสา/ความดี',           'เก็บทรัพย์สินของมีค่าส่งคืนเจ้าของ',            10,  8],
            ['B03', 'bonus',  'สร้างชื่อเสียง',            'เป็นตัวแทนและสร้างชื่อเสียงให้สถานศึกษา',       10,  9],
            ['B04', 'bonus',  'บำเพ็ญประโยชน์',           'เข้าร่วมกิจกรรมบำเพ็ญประโยชน์แก้คะแนนความประพฤติ', 5, 10],
        ];
        $insRule = $pdo->prepare('INSERT INTO discipline_rules (rule_code, rule_type, category, title, points, sort_order, is_active, created_at) VALUES (:c, :rt, :cat, :ttl, :pts, :ord, 1, :t)');
        foreach ($defaultRules as $dr) {
            $insRule->execute([':c' => $dr[0], ':rt' => $dr[1], ':cat' => $dr[2], ':ttl' => $dr[3], ':pts' => $dr[4], ':ord' => $dr[5], ':t' => $nowRule]);
        }
    }

    // Ensure semester & academic_year exist on attendance_records (v2.12.0 high-scale term isolation)
    $attCols = [];
    foreach ($pdo->query('PRAGMA table_info(attendance_records)')->fetchAll() as $col) {
        $attCols[strtolower((string)$col['name'])] = true;
    }
    if (!isset($attCols['semester'])) {
        $pdo->exec("ALTER TABLE attendance_records ADD COLUMN semester TEXT NOT NULL DEFAULT ''");
    }
    if (!isset($attCols['academic_year'])) {
        $pdo->exec("ALTER TABLE attendance_records ADD COLUMN academic_year TEXT NOT NULL DEFAULT ''");
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_attendance_term_stu ON attendance_records(semester, academic_year, student_id, status)');

    // Seed default settings if missing
    $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings (setting_key, setting_value) VALUES (:k, :v)');
    foreach (default_portal_settings() as $k => $v) {
        $stmt->execute([':k' => $k, ':v' => $v]);
    }
}

function get_settings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $defaults = default_portal_settings();
    $rows = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
    foreach ($rows as $row) {
        $defaults[$row['setting_key']] = $row['setting_value'];
    }
    $cache = $defaults;
    return $cache;
}

function set_setting(string $key, string $value): void
{
    $stmt = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
    $stmt->execute([':k' => $key, ':v' => $value]);
    get_settings(true);
}

function save_settings(array $pairs): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
        foreach ($pairs as $k => $v) {
            $stmt->execute([':k' => (string)$k, ':v' => (string)$v]);
        }
        $pdo->commit();
        get_settings(true);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function portal_has_admin(): bool
{
    $count = (int)db()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    return $count > 0;
}

/**
 * Guess official Thai OBEC subject group ID from subject_code Thai prefix (ท/ค/ว/ส/พ/ศ/ง/อ/จ/ฝ/ญ/ก)
 */
function guess_subject_group_id_by_code(string $subjectCode, array $groupCodeToId): int
{
    $sc = trim($subjectCode);
    if ($sc === '') {
        return 0;
    }
    $first = function_exists('mb_substr') ? mb_substr($sc, 0, 1, 'UTF-8') : substr($sc, 0, 1);
    $prefixMap = [
        'ท' => '01',
        'ค' => '02',
        'ว' => '03',
        'ส' => '04',
        'พ' => '05',
        'ศ' => '06',
        'ง' => '07',
        'อ' => '08',
        'จ' => '08',
        'ฝ' => '08',
        'ญ' => '08',
        'ก' => '09',
    ];
    if (isset($prefixMap[$first]) && isset($groupCodeToId[$prefixMap[$first]])) {
        return (int)$groupCodeToId[$prefixMap[$first]];
    }
    return 0;
}

function get_all_subject_groups(): array
{
    return db()->query('
        SELECT sg.*,
               (SELECT COUNT(*) FROM subjects s WHERE s.group_id = sg.id) AS subject_count
        FROM subject_groups sg
        ORDER BY sg.sort_order ASC, sg.group_code ASC, sg.id ASC
    ')->fetchAll();
}

/**
 * High-Scale SQLite Helper: safely execute any "WHERE col IN ({IN})" query in chunks
 * so large schools (1,000 - 10,000+ students) NEVER hit SQLITE_MAX_VARIABLE_NUMBER (999 on legacy SQLite).
 *
 * @param string $sqlTemplate   SQL containing literal "{IN}" placeholder inside IN ({IN})
 * @param array  $ids           List of values to bind into {IN}
 * @param array  $prefixParams  Positional params BEFORE {IN}
 * @param array  $suffixParams  Positional params AFTER {IN}
 * @param int    $chunkSize     Max values per SQLite statement (default 400)
 * @return array                Combined fetchAll() rows across all chunks
 */
function db_fetch_in_chunks(string $sqlTemplate, array $ids, array $prefixParams = [], array $suffixParams = [], int $chunkSize = 400): array
{
    if (empty($ids)) {
        return [];
    }
    $uniqueIds = array_values(array_unique(array_map('strval', $ids)));
    $pdo       = db();
    $chunkSize = max(50, min(800, $chunkSize));
    $allRows   = [];

    foreach (array_chunk($uniqueIds, $chunkSize) as $chunk) {
        $ph   = implode(',', array_fill(0, count($chunk), '?'));
        $sql  = str_replace('{IN}', $ph, $sqlTemplate);
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge($prefixParams, $chunk, $suffixParams));
        $rows = $stmt->fetchAll();
        if (!empty($rows)) {
            foreach ($rows as $row) {
                $allRows[] = $row;
            }
        }
    }
    return $allRows;
}

/**
 * Central Security & PDPA Audit Logger (tracks logins, grade approvals, backups, updates, conduct actions).
 * Auto-prunes oldest rows lazily above 10,000 entries to keep portal.sqlite compact.
 */
function db_log_audit(string $actionCode, string $targetInfo = '', string $detail = '', ?string $role = null, ?string $actorId = null, ?string $actorName = null): void
{
    try {
        if ($role === null) {
            if (function_exists('is_admin_logged_in') && is_admin_logged_in()) {
                $adm       = current_admin();
                $role      = 'admin';
                $actorId   = $actorId ?? (string)($adm['username'] ?? 'admin');
                $actorName = $actorName ?? (string)($adm['full_name'] ?? 'ฝ่ายวิชาการ');
            } elseif (function_exists('is_teacher_logged_in') && is_teacher_logged_in()) {
                $t         = current_teacher();
                $role      = 'teacher';
                $actorId   = $actorId ?? (string)($t['teacher_code'] ?? '');
                $actorName = $actorName ?? (string)($t['full_name'] ?? 'ครูผู้สอน');
            } elseif (function_exists('is_student_logged_in') && is_student_logged_in()) {
                $role      = 'student';
                $actorId   = $actorId ?? (string)($_SESSION['st_student_id'] ?? '');
                $actorName = $actorName ?? (string)($_SESSION['st_student_name'] ?? 'นักเรียน');
            } else {
                $role      = 'guest';
                $actorId   = $actorId ?? '';
                $actorName = $actorName ?? '';
            }
        }

        $ip = function_exists('get_client_ip') ? get_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $ua = function_exists('summarize_user_agent')
            ? summarize_user_agent((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))
            : substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120);

        $pdo = db();
        $pdo->prepare('
            INSERT INTO security_audit_logs
                (actor_role, actor_id, actor_name, action_code, target_info, detail, ip_address, user_agent, created_at)
            VALUES (:r, :aid, :aname, :act, :tgt, :dtl, :ip, :ua, :t)
        ')->execute([
            ':r'     => substr((string)$role, 0, 24),
            ':aid'   => substr((string)($actorId ?? ''), 0, 64),
            ':aname' => substr((string)($actorName ?? ''), 0, 120),
            ':act'   => substr(trim($actionCode), 0, 64),
            ':tgt'   => substr(trim($targetInfo), 0, 180),
            ':dtl'   => substr(trim($detail), 0, 500),
            ':ip'    => substr($ip, 0, 64),
            ':ua'    => substr($ua, 0, 120),
            ':t'     => date('Y-m-d H:i:s'),
        ]);

        // Periodic lazy trim (1% chance): keep latest 10,000 audit entries so SQLite stays lean
        if (mt_rand(1, 100) === 1) {
            $pdo->exec('DELETE FROM security_audit_logs WHERE id NOT IN (SELECT id FROM security_audit_logs ORDER BY id DESC LIMIT 10000)');
        }
    } catch (Throwable $ex) {
        // Never break primary user flow if audit logging fails
    }
}

