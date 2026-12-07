/**
 * StudentTest Web Portal - Vanilla JS Helpers (Zero external dependencies)
 */
document.addEventListener('DOMContentLoaded', function () {
    // 1. Password visibility toggle
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var targetId = btn.getAttribute('data-toggle-password');
            var input = document.getElementById(targetId);
            if (!input) return;
            var isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            btn.setAttribute('aria-pressed', isPassword ? 'true' : 'false');
        });
    });

    // 2. Drag & drop .STDB upload zone
    var dropzone = document.getElementById('stdbDropzone');
    var fileInput = document.getElementById('stdbFileInput');
    var fileLabel = document.getElementById('stdbFileName');

    if (dropzone && fileInput) {
        function updateSelectedFile(files) {
            if (files && files.length > 0 && fileLabel) {
                var f = files[0];
                var sizeKb = (f.size / 1024).toFixed(1);
                fileLabel.textContent = 'ไฟล์ที่เลือก: ' + f.name + ' (' + sizeKb + ' KB)';
            }
        }

        dropzone.addEventListener('click', function () {
            fileInput.click();
        });

        fileInput.addEventListener('change', function () {
            updateSelectedFile(fileInput.files);
        });

        ['dragenter', 'dragover'].forEach(function (evtName) {
            dropzone.addEventListener(evtName, function (e) {
                e.preventDefault();
                dropzone.classList.add('dragover');
            });
        });

        ['dragleave', 'drop'].forEach(function (evtName) {
            dropzone.addEventListener(evtName, function (e) {
                e.preventDefault();
                dropzone.classList.remove('dragover');
            });
        });

        dropzone.addEventListener('drop', function (e) {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                fileInput.files = e.dataTransfer.files;
                updateSelectedFile(e.dataTransfer.files);
            }
        });
    }

    // 3. Settings page tabs (supports URL hash & hides main submit button on account tab)
    var tabButtons = document.querySelectorAll('[data-tab-target]');
    var mainSubmitWrap = document.getElementById('siteSettingsSubmitWrap');

    function activateTab(targetId) {
        var matched = false;
        tabButtons.forEach(function (b) {
            var isTarget = b.getAttribute('data-tab-target') === targetId;
            b.classList.toggle('active', isTarget);
            if (isTarget) matched = true;
        });
        if (!matched) return;
        document.querySelectorAll('.tab-panel').forEach(function (p) {
            p.classList.toggle('active', p.id === targetId);
        });
        if (mainSubmitWrap) {
            mainSubmitWrap.style.display = (targetId === 'tab-account') ? 'none' : '';
        }
    }

    if (tabButtons.length > 0) {
        tabButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                activateTab(btn.getAttribute('data-tab-target'));
            });
        });
        if (window.location.hash && window.location.hash.length > 1) {
            activateTab(window.location.hash.substring(1));
        }
    }

    // 4. Live theme color presets in Admin Settings
    document.querySelectorAll('[data-theme-preset]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var primary = btn.getAttribute('data-primary');
            var secondary = btn.getAttribute('data-secondary');
            var accent = btn.getAttribute('data-accent');
            var pInput = document.getElementById('theme_primary');
            var sInput = document.getElementById('theme_secondary');
            var aInput = document.getElementById('theme_accent');
            if (pInput && primary) pInput.value = primary;
            if (sInput && secondary) sInput.value = secondary;
            if (aInput && accent) aInput.value = accent;
            document.documentElement.style.setProperty('--primary', primary);
            document.documentElement.style.setProperty('--secondary', secondary);
            document.documentElement.style.setProperty('--accent', accent);
        });
    });

    // 5. Teacher Evaluation Modal on student_dashboard.php
    var evalModal = document.getElementById('evalModal');
    if (evalModal) {
        var evalForm    = document.getElementById('evalForm');
        var evalSub     = document.getElementById('evalModalSub');
        var evalProjIn  = document.getElementById('evalProjectId');
        var evalSubjIn  = document.getElementById('evalSubjectCode');

        function openEvalModal(btn) {
            var pid   = btn.getAttribute('data-project-id') || '';
            var code  = btn.getAttribute('data-subject-code') || '';
            var name  = btn.getAttribute('data-subject-name') || '';
            var tName = btn.getAttribute('data-teacher-name') || '-';
            if (evalForm) evalForm.reset();
            if (evalProjIn) evalProjIn.value = pid;
            if (evalSubjIn) evalSubjIn.value = code;
            if (evalSub) {
                evalSub.textContent = 'รายวิชา ' + code + ' ' + name + ' | ครูผู้สอน: ' + tName;
            }
            evalModal.classList.add('open');
            evalModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        }

        function closeEvalModal() {
            evalModal.classList.remove('open');
            evalModal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }

        document.querySelectorAll('[data-open-eval]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openEvalModal(btn);
            });
        });

        document.querySelectorAll('[data-close-eval]').forEach(function (btn) {
            btn.addEventListener('click', closeEvalModal);
        });

        evalModal.addEventListener('click', function (e) {
            if (e.target === evalModal) closeEvalModal();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && evalModal.classList.contains('open')) {
                closeEvalModal();
            }
        });
    }
});
