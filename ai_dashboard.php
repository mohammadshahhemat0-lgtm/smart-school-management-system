
<?php
session_start();
require_once 'database.php';
requireRole(1);
?>
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>AI ډشبورډ | اډمین</title>

    <!-- Bootstrap RTL -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        /* ══════════════════════════════════════════
           TOKENS
        ══════════════════════════════════════════ */
        :root {
            --navy:       #0d2240;
            --navy-mid:   #1a3a6b;
            --accent:     #4f8ef7;
            --accent-glow:#4f8ef733;
            --success:    #22c55e;
            --warning:    #f59e0b;
            --danger:     #ef4444;
            --surface:    #ffffff;
            --bg:         #f0f4fb;
            --border:     #e2e8f0;
            --text:       #1e293b;
            --muted:      #64748b;
            --sidebar-w:  270px;
            --radius-lg:  18px;
            --radius-xl:  24px;
            --shadow-sm:  0 2px 8px rgba(13,34,64,.06);
            --shadow-md:  0 6px 24px rgba(13,34,64,.10);
            --shadow-lg:  0 12px 40px rgba(13,34,64,.14);
            --font:       'Vazirmatn', sans-serif;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        html, body {
            height: 100%;
            font-family: var(--font);
            background: var(--bg);
            color: var(--text);
            overflow-x: hidden;
        }

        /* ══════════════════════════════════════════
           LAYOUT SHELL
        ══════════════════════════════════════════ */
        .shell {
            display: flex;
            min-height: 100vh;
        }

        /* ══════════════════════════════════════════
           SIDEBAR
        ══════════════════════════════════════════ */
        .sidebar {
            width: var(--sidebar-w);
            flex-shrink: 0;
            background: var(--navy);
            display: flex;
            flex-direction: column;
            position: fixed;
            inset: 0 auto 0 0; /* LTR: left fixed */
            right: auto;
            left: 0;
            z-index: 900;
            transition: transform .3s cubic-bezier(.4,0,.2,1);
            overflow-y: auto;
            overflow-x: hidden;
        }
        /* RTL override: sidebar on the right */
        [dir="rtl"] .sidebar {
            left: auto;
            right: 0;
        }

        .sidebar-brand {
            padding: 28px 22px 22px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid rgba(255,255,255,.08);
        }
        .brand-icon {
            width: 44px; height: 44px;
            background: var(--accent);
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.25rem;
            color: #fff;
            flex-shrink: 0;
        }
        .brand-text { color: #fff; }
        .brand-text strong { display: block; font-size: .95rem; font-weight: 600; }
        .brand-text small { font-size: .72rem; color: rgba(255,255,255,.5); }

        .sidebar-nav { padding: 14px 0; flex: 1; }
        .nav-label {
            font-size: .65rem;
            font-weight: 700;
            letter-spacing: .08em;
            color: rgba(255,255,255,.35);
            padding: 14px 22px 6px;
            text-transform: uppercase;
        }
        .nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 22px;
            color: rgba(255,255,255,.65);
            text-decoration: none;
            font-size: .875rem;
            font-weight: 400;
            border-radius: 0;
            transition: background .2s, color .2s;
            cursor: pointer;
            border: none;
            background: none;
            width: 100%;
            text-align: right;
        }
        .nav-link .nav-icon {
            width: 32px; height: 32px;
            border-radius: 9px;
            display: flex; align-items: center; justify-content: center;
            font-size: .9rem;
            background: rgba(255,255,255,.07);
            flex-shrink: 0;
            transition: background .2s;
        }
        .nav-link:hover { color: #fff; background: rgba(255,255,255,.06); }
        .nav-link:hover .nav-icon { background: rgba(255,255,255,.13); }
        .nav-link.active { color: #fff; background: rgba(79,142,247,.18); }
        .nav-link.active .nav-icon { background: var(--accent); }

        .sidebar-footer {
            padding: 16px 22px;
            border-top: 1px solid rgba(255,255,255,.08);
            font-size: .78rem;
            color: rgba(255,255,255,.35);
            text-align: center;
        }

        /* ══════════════════════════════════════════
           MAIN
        ══════════════════════════════════════════ */
        .main {
            flex: 1;
            margin-right: var(--sidebar-w); /* RTL */
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            transition: margin .3s cubic-bezier(.4,0,.2,1);
        }
        [dir="ltr"] .main { margin-left: var(--sidebar-w); margin-right: 0; }

        /* ══════════════════════════════════════════
           TOPBAR
        ══════════════════════════════════════════ */
        .topbar {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            padding: 0 28px;
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            position: sticky;
            top: 0;
            z-index: 800;
        }
        .topbar-start { display: flex; align-items: center; gap: 12px; }

        .btn-menu {
            width: 38px; height: 38px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: var(--surface);
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            color: var(--muted);
            transition: background .2s, color .2s;
        }
        .btn-menu:hover { background: var(--bg); color: var(--text); }

        .topbar-title { font-size: .95rem; font-weight: 600; }
        .topbar-sub   { font-size: .75rem; color: var(--muted); }

        .topbar-end { display: flex; align-items: center; gap: 10px; }

        .avatar {
            width: 36px; height: 36px;
            border-radius: 50%;
            background: var(--navy-mid);
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: .85rem;
            font-weight: 600;
        }

        .badge-online {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: .72rem;
            color: var(--success);
            font-weight: 500;
        }
        .badge-online::before {
            content: '';
            width: 7px; height: 7px;
            border-radius: 50%;
            background: var(--success);
            flex-shrink: 0;
            animation: pulse-dot 2s infinite;
        }
        @keyframes pulse-dot {
            0%,100% { opacity: 1; transform: scale(1); }
            50% { opacity: .5; transform: scale(1.3); }
        }

        /* ══════════════════════════════════════════
           PAGE BODY
        ══════════════════════════════════════════ */
        .page-body {
            flex: 1;
            padding: 28px;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        /* ══════════════════════════════════════════
           PAGE HEADER STRIP
        ══════════════════════════════════════════ */
        .page-strip {
            background: linear-gradient(135deg, var(--navy-mid) 0%, #2055aa 100%);
            border-radius: var(--radius-xl);
            padding: 24px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            position: relative;
            overflow: hidden;
        }
        .page-strip::after {
            content: '\f544'; /* fa-robot */
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            position: absolute;
            left: 24px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 5rem;
            color: rgba(255,255,255,.05);
            pointer-events: none;
        }
        [dir="rtl"] .page-strip::after { left: auto; right: 24px; }

        .strip-text h1 { font-size: 1.35rem; font-weight: 700; color: #fff; margin-bottom: 4px; }
        .strip-text p  { font-size: .82rem; color: rgba(255,255,255,.65); margin: 0; }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,.15);
            color: #fff;
            border: 1px solid rgba(255,255,255,.25);
            border-radius: 30px;
            padding: 8px 18px;
            font-size: .82rem;
            font-weight: 500;
            text-decoration: none;
            transition: background .2s;
            backdrop-filter: blur(4px);
        }
        .btn-back:hover { background: rgba(255,255,255,.25); color: #fff; }

        /* ══════════════════════════════════════════
           QUICK ACTION CARDS
        ══════════════════════════════════════════ */
        .qa-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 16px;
        }

        .qa-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            padding: 20px;
            cursor: pointer;
            transition: transform .25s, box-shadow .25s, border-color .25s;
            position: relative;
            overflow: hidden;
        }
        .qa-card::before {
            content: '';
            position: absolute;
            inset: 0;
            opacity: 0;
            transition: opacity .25s;
        }
        .qa-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); border-color: transparent; }
        .qa-card:hover::before { opacity: 1; }
        .qa-card:active { transform: translateY(-1px); }

        /* color variants */
        .qa-card.purple::before { background: rgba(118,75,162,.04); }
        .qa-card.blue::before   { background: rgba(30,60,114,.04); }
        .qa-card.green::before  { background: rgba(34,197,94,.04); }
        .qa-card.orange::before { background: rgba(245,158,11,.04); }

        .qa-card:hover.purple { border-color: rgba(118,75,162,.25); }
        .qa-card:hover.blue   { border-color: rgba(30,60,114,.25); }
        .qa-card:hover.green  { border-color: rgba(34,197,94,.25); }
        .qa-card:hover.orange { border-color: rgba(245,158,11,.25); }

        .qa-icon {
            width: 46px; height: 46px;
            border-radius: 13px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.2rem;
            margin-bottom: 14px;
        }
        .qa-icon.purple { background: rgba(118,75,162,.12); color: #764ba2; }
        .qa-icon.blue   { background: rgba(30,60,114,.1);   color: #1e3c72; }
        .qa-icon.green  { background: rgba(34,197,94,.12);  color: #16a34a; }
        .qa-icon.orange { background: rgba(245,158,11,.12); color: #d97706; }

        .qa-card h6 { font-size: .875rem; font-weight: 600; margin-bottom: 6px; }
        .qa-card p  { font-size: .76rem; color: var(--muted); margin: 0; line-height: 1.5; }

        /* ══════════════════════════════════════════
           CHAT CONTAINER
        ══════════════════════════════════════════ */
        .chat-wrap {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-sm);
            display: flex;
            flex-direction: column;
            height: 560px;
            overflow: hidden;
        }

        /* chat header */
        .chat-head {
            padding: 14px 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 12px;
            background: var(--surface);
            flex-shrink: 0;
        }
        .chat-head-icon {
            width: 42px; height: 42px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--accent), #7c3aed);
            display: flex; align-items: center; justify-content: center;
            color: #fff;
            font-size: 1rem;
            flex-shrink: 0;
        }
        .chat-head-info strong { font-size: .875rem; display: block; }
        .chat-head-info small  { font-size: .73rem; }

        .chat-head-actions {
            margin-right: auto; /* RTL pushes to left */
            display: flex;
            gap: 6px;
        }
        [dir="rtl"] .chat-head-actions { margin-right: 0; margin-left: auto; }

        .btn-icon-sm {
            width: 32px; height: 32px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: transparent;
            color: var(--muted);
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            font-size: .8rem;
            transition: background .2s, color .2s;
        }
        .btn-icon-sm:hover { background: var(--bg); color: var(--text); }

        /* chat messages */
        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
            display: flex;
            flex-direction: column;
            gap: 14px;
            background: var(--bg);
            scroll-behavior: smooth;
        }
        .chat-messages::-webkit-scrollbar { width: 4px; }
        .chat-messages::-webkit-scrollbar-track { background: transparent; }
        .chat-messages::-webkit-scrollbar-thumb { background: var(--border); border-radius: 4px; }

        /* bubble */
        .bubble-row {
            display: flex;
            align-items: flex-end;
            gap: 8px;
        }
        .bubble-row.user { flex-direction: row-reverse; }

        .bubble-avatar {
            width: 30px; height: 30px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: .75rem;
            flex-shrink: 0;
            font-weight: 600;
        }
        .bubble-avatar.ai   { background: linear-gradient(135deg,#4f8ef7,#7c3aed); color: #fff; }
        .bubble-avatar.user { background: var(--navy-mid); color: #fff; }

        .bubble {
            max-width: 72%;
            padding: 11px 16px;
            border-radius: 18px;
            font-size: .875rem;
            line-height: 1.65;
            word-wrap: break-word;
            box-shadow: var(--shadow-sm);
        }
        .bubble.ai {
            background: var(--surface);
            color: var(--text);
            border-bottom-right-radius: 5px;
        }
        [dir="rtl"] .bubble.ai { border-bottom-right-radius: 18px; border-bottom-left-radius: 5px; }

        .bubble.user {
            background: var(--navy-mid);
            color: #fff;
            border-bottom-left-radius: 5px;
        }
        [dir="rtl"] .bubble.user { border-bottom-left-radius: 18px; border-bottom-right-radius: 5px; }

        .bubble-time {
            font-size: .65rem;
            color: var(--muted);
            padding: 0 6px;
            align-self: flex-end;
            white-space: nowrap;
        }

        /* typing */
        .typing-row {
            display: none;
            align-items: flex-end;
            gap: 8px;
        }
        .typing-dots {
            background: var(--surface);
            padding: 10px 16px;
            border-radius: 18px;
            border-bottom-left-radius: 5px;
            display: inline-flex;
            gap: 4px;
            align-items: center;
            box-shadow: var(--shadow-sm);
        }
        [dir="rtl"] .typing-dots { border-bottom-left-radius: 18px; border-bottom-right-radius: 5px; }

        .typing-dots span {
            width: 7px; height: 7px;
            border-radius: 50%;
            background: var(--muted);
            display: inline-block;
            animation: tdot 1.4s infinite;
        }
        .typing-dots span:nth-child(2) { animation-delay: .18s; }
        .typing-dots span:nth-child(3) { animation-delay: .36s; }
        @keyframes tdot { 0%,80%,100%{transform:translateY(0)} 40%{transform:translateY(-6px)} }

        /* chat input */
        .chat-input-bar {
            padding: 14px 16px;
            background: var(--surface);
            border-top: 1px solid var(--border);
            display: flex;
            align-items: flex-end;
            gap: 10px;
            flex-shrink: 0;
        }
        .input-field {
            flex: 1;
            background: var(--bg);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 10px 16px;
            font-family: var(--font);
            font-size: .875rem;
            color: var(--text);
            resize: none;
            max-height: 120px;
            min-height: 42px;
            outline: none;
            transition: border-color .2s;
            direction: rtl;
            line-height: 1.5;
        }
        .input-field:focus { border-color: var(--accent); }
        .input-field::placeholder { color: var(--muted); }

        .btn-send {
            width: 42px; height: 42px;
            border-radius: 12px;
            border: none;
            background: var(--accent);
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            font-size: .9rem;
            flex-shrink: 0;
            transition: background .2s, transform .15s, box-shadow .2s;
            box-shadow: 0 3px 10px var(--accent-glow);
        }
        .btn-send:hover  { background: #3b7de0; transform: scale(1.05); }
        .btn-send:active { transform: scale(.97); }
        .btn-send:disabled { opacity: .5; cursor: not-allowed; transform: none; }

        /* progress / analysis badge */
        .analysis-progress {
            display: none;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            background: rgba(79,142,247,.08);
            border-radius: 12px;
            font-size: .8rem;
            color: var(--accent);
            font-weight: 500;
        }
        .analysis-progress.visible { display: flex; }
        .spinner-ring {
            width: 18px; height: 18px;
            border: 2px solid var(--accent-glow);
            border-top-color: var(--accent);
            border-radius: 50%;
            animation: spin .8s linear infinite;
            flex-shrink: 0;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* toast */
        .toast-stack {
            position: fixed;
            bottom: 24px;
            left: 24px;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 8px;
            max-width: 320px;
        }
        [dir="rtl"] .toast-stack { left: auto; right: 24px; }

        .toast-item {
            background: var(--navy);
            color: #fff;
            padding: 12px 18px;
            border-radius: 12px;
            font-size: .8rem;
            box-shadow: var(--shadow-lg);
            animation: slideUp .3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .toast-item.success { border-right: 3px solid var(--success); }
        .toast-item.error   { border-right: 3px solid var(--danger); }
        [dir="rtl"] .toast-item.success { border-right: none; border-left: 3px solid var(--success); }
        [dir="rtl"] .toast-item.error   { border-right: none; border-left: 3px solid var(--danger); }

        @keyframes slideUp { from { opacity:0; transform:translateY(12px); } to { opacity:1; transform:none; } }

        /* ══════════════════════════════════════════
           RESPONSIVE
        ══════════════════════════════════════════ */
        @media (max-width: 992px) {
            .sidebar { transform: translateX(100%); }
            [dir="rtl"] .sidebar { transform: translateX(100%); }
            .sidebar.open { transform: translateX(0); }
            .main { margin-right: 0; margin-left: 0; }
            .overlay { display: block !important; }
        }

        .overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,.4);
            z-index: 850;
        }

        @media (max-width: 640px) {
            .page-body { padding: 14px; gap: 16px; }
            .topbar { padding: 0 14px; }
            .chat-wrap { height: 480px; }
            .qa-grid { grid-template-columns: 1fr 1fr; }
            .bubble { max-width: 88%; }
        }
    </style>
</head>
<body>

<!-- Overlay (mobile) -->
<div class="overlay" id="overlay" onclick="closeSidebar()"></div>

<!-- Toast Stack -->
<div class="toast-stack" id="toastStack"></div>

<!-- ════════════════ SHELL ════════════════ -->
<div class="shell">

    <!-- ════ SIDEBAR ════ -->
    <aside class="sidebar" id="sidebar" role="navigation" aria-label="اصلي مینو">
        <div class="sidebar-brand">
            <div class="brand-icon"><i class="fas fa-school"></i></div>
            <div class="brand-text">
                <strong>د ښوونځي سیسټم</strong>
                <small>مدیریت پینل</small>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-label">اصلي مینو</div>

            <a class="nav-link" onclick="go('students.php')">
                <span class="nav-icon"><i class="fas fa-users"></i></span>
                زده کونکي
            </a>
            <a class="nav-link" onclick="go('attendance_take.php')">
                <span class="nav-icon"><i class="fas fa-calendar-check"></i></span>
                حاضري
            </a>
            <a class="nav-link" onclick="go('student_fees.php')">
                <span class="nav-icon"><i class="fas fa-coins"></i></span>
                فیسونه
            </a>
            <a class="nav-link" onclick="go('manage_classes.php')">
                <span class="nav-icon"><i class="fas fa-building"></i></span>
                ټولګي
            </a>
            <a class="nav-link" onclick="go('marks_entry.php')">
                <span class="nav-icon"><i class="fas fa-chart-line"></i></span>
                امتحان مدیریت
            </a>

            <div class="nav-label">هوښیار سیسټم</div>
            <a class="nav-link active" onclick="go('ai_dashboard.php')">
                <span class="nav-icon"><i class="fas fa-robot"></i></span>
                د AI ډشبورډ
            </a>
        </nav>

        <div class="sidebar-footer">v2.0 &nbsp;·&nbsp; AI سیسټم</div>
    </aside>

    <!-- ════ MAIN ════ -->
    <div class="main" id="main">

        <!-- Topbar -->
        <header class="topbar">
            <div class="topbar-start">
                <button class="btn-menu" id="menuBtn" aria-label="مینو"
                    onclick="toggleSidebar()">
                    <i class="fas fa-bars"></i>
                </button>
                <div>
                    <div class="topbar-title">AI ډشبورډ</div>
                    <div class="topbar-sub">مصنوعي ذکاء سیسټم</div>
                </div>
            </div>
            <div class="topbar-end">
                <span class="badge-online">آنلاین</span>
                <div class="avatar">اډ</div>
            </div>
        </header>

        <!-- Page Body -->
        <main class="page-body">

            <!-- Strip header -->
            <div class="page-strip">
                <div class="strip-text">
                    <h1><i class="fas fa-robot" style="margin-left:8px"></i> د AI سمارټ مرستیال</h1>
                    <p>د زده کونکو، امتحانونو او حاضري اتوماتیک تحلیل او راپورونه</p>
                </div>
                <a href="admin_dashboard.php" class="btn-back">
                    <i class="fas fa-arrow-right"></i> بیرته ډشبورډ
                </a>
            </div>

            <!-- Quick Actions -->
            <div class="qa-grid">

                <div class="qa-card purple"
                     onclick="quickSend('د امتحانونو د نمرو عمومي تحلیل او راپور جوړ کړه.')"
                     role="button" tabindex="0"
                     aria-label="د امتحانونو تحلیل">
                    <div class="qa-icon purple"><i class="fas fa-chart-pie"></i></div>
                    <h6>د امتحانونو تحلیل</h6>
                    <p>د نمرو، فیصدي او کمزورتیاوو اتوماتیک راپور.</p>
                </div>

                <div class="qa-card blue"
                     onclick="quickSend('هغه زده کوونکي چې غیرحاضري یې ډیره ده وپیژنه او د حل لاره ورته جوړه کړه.')"
                     role="button" tabindex="0"
                     aria-label="د حاضرۍ تحلیل">
                    <div class="qa-icon blue"><i class="fas fa-user-check"></i></div>
                    <h6>د حاضرۍ تحلیل</h6>
                    <p>هغه زده کونکي چې غیرحاضري یې زیاته ده.</p>
                </div>

                <div class="qa-card green"
                     onclick="quickSend('د ښوونځي د پرمختګ لپاره نوي وړاندیزونه او د مینهج اصلاحات راته ووایه.')"
                     role="button" tabindex="0"
                     aria-label="توصیې">
                    <div class="qa-icon green"><i class="fas fa-lightbulb"></i></div>
                    <h6>توصیې او وړاندیزونه</h6>
                    <p>د تدریس کیفیت ښه کولو هوښیار وړاندیزونه.</p>
                </div>

                <div class="qa-card orange"
                     onclick="runLoopAnalysis()"
                     role="button" tabindex="0"
                     aria-label="د زده کوونکو لوپ تحلیل">
                    <div class="qa-icon orange"><i class="fas fa-database"></i></div>
                    <h6>د زده کوونکو تحلیل</h6>
                    <p>د ټولو زده کونکو فعالیت تحلیل او ذخیره.</p>
                </div>

            </div>

            <!-- Analysis Progress Bar -->
            <div class="analysis-progress" id="analysisProgress">
                <div class="spinner-ring"></div>
                <span id="progressText">د تحلیل پروسه روانه ده… مهرباني وکړئ انتظار وکړئ.</span>
            </div>

            <!-- Chat -->
            <div class="chat-wrap" role="region" aria-label="د AI چټ">

                <!-- Head -->
                <div class="chat-head">
                    <div class="chat-head-icon"><i class="fas fa-robot"></i></div>
                    <div class="chat-head-info">
                        <strong>Groq · Llama 3.3 70B</strong>
                        <small class="badge-online">فعال او آنلاین</small>
                    </div>
                    <div class="chat-head-actions">
                        <button class="btn-icon-sm" onclick="clearChat()" title="د چټ پاکول">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
                </div>

                <!-- Messages -->
                <div class="chat-messages" id="chatMessages">

                    <div class="bubble-row">
                        <div class="bubble-avatar ai"><i class="fas fa-robot"></i></div>
                        <div class="bubble ai">
                            ښه راغلاست اډمین صاحب! زه ستاسو د ښوونځي د مدیریت AI مرستیال یم. پورته بټنونه وکاروئ یا خپله پوښتنه ولیکئ. 🎓
                        </div>
                        <span class="bubble-time" id="initTime"></span>
                    </div>

                    <!-- Typing indicator -->
                    <div class="typing-row" id="typingRow">
                        <div class="bubble-avatar ai"><i class="fas fa-robot"></i></div>
                        <div class="typing-dots">
                            <span></span><span></span><span></span>
                        </div>
                    </div>

                </div>

                <!-- Input -->
                <div class="chat-input-bar">
                    <textarea
                        id="chatInput"
                        class="input-field"
                        placeholder="خپله پوښتنه دلته ولیکئ…"
                        rows="1"
                        aria-label="د پیغام ډګر"
                    ></textarea>
                    <button class="btn-send" id="sendBtn" aria-label="لېږل">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </div>

            </div><!-- /chat-wrap -->

        </main><!-- /page-body -->
    </div><!-- /main -->
</div><!-- /shell -->


<script>
/* ═══════════════════════════════════════════
   UTILITIES
═══════════════════════════════════════════ */
function go(url) { window.location.href = url; }

function nowTime() {
    return new Date().toLocaleTimeString('ps-AF', { hour:'2-digit', minute:'2-digit' });
}

function toast(msg, type = 'success') {
    const stack = document.getElementById('toastStack');
    const el = document.createElement('div');
    el.className = `toast-item ${type}`;
    el.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${msg}`;
    stack.appendChild(el);
    setTimeout(() => el.remove(), 4000);
}

/* ═══════════════════════════════════════════
   SIDEBAR
═══════════════════════════════════════════ */
function toggleSidebar() {
    const sb = document.getElementById('sidebar');
    const ov = document.getElementById('overlay');
    sb.classList.toggle('open');
    ov.style.display = sb.classList.contains('open') ? 'block' : 'none';
}
function closeSidebar() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('overlay').style.display = 'none';
}

/* ═══════════════════════════════════════════
   CHAT CORE
═══════════════════════════════════════════ */
const chatMessages = document.getElementById('chatMessages');
const chatInput    = document.getElementById('chatInput');
const sendBtn      = document.getElementById('sendBtn');
const typingRow    = document.getElementById('typingRow');

// init timestamp
document.getElementById('initTime').textContent = nowTime();

// auto-resize textarea
chatInput.addEventListener('input', () => {
    chatInput.style.height = 'auto';
    chatInput.style.height = Math.min(chatInput.scrollHeight, 120) + 'px';
});

function scrollToBottom() {
    chatMessages.scrollTop = chatMessages.scrollHeight;
}

function appendBubble(text, sender) {
    const row = document.createElement('div');
    row.className = `bubble-row ${sender}`;

    const avatar = document.createElement('div');
    avatar.className = `bubble-avatar ${sender}`;
    avatar.innerHTML = sender === 'ai'
        ? '<i class="fas fa-robot"></i>'
        : '<i class="fas fa-user"></i>';

    const bubble = document.createElement('div');
    bubble.className = `bubble ${sender}`;
    bubble.innerHTML = text.replace(/\n/g, '<br>');

    const time = document.createElement('span');
    time.className = 'bubble-time';
    time.textContent = nowTime();

    row.appendChild(avatar);
    row.appendChild(bubble);
    row.appendChild(time);

    // insert before typing indicator
    chatMessages.insertBefore(row, typingRow);
    scrollToBottom();
}

function setTyping(visible) {
    typingRow.style.display = visible ? 'flex' : 'none';
    scrollToBottom();
}

function setInputLocked(locked) {
    chatInput.disabled = locked;
    sendBtn.disabled   = locked;
}

async function sendMessage(text) {
    text = text.trim();
    if (!text) return;

    appendBubble(text, 'user');
    chatInput.value = '';
    chatInput.style.height = 'auto';
    setTyping(true);
    setInputLocked(true);

    try {
        const fd = new FormData();
        fd.append('prompt', text);

        const res = await fetch('groq.php', { method: 'POST', body: fd });

        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const reply = await res.text();
        setTyping(false);
        appendBubble(reply || 'ځواب ترلاسه نه شو.', 'ai');

    } catch (err) {
        setTyping(false);
        appendBubble('بښنه غواړم، له سرور سره اړیکه ونه شوه. بیا هڅه وکړئ.', 'ai');
        toast('د سرور سره اړیکه ناکامه شوه.', 'error');
        console.error('Chat error:', err);
    } finally {
        setInputLocked(false);
        chatInput.focus();
    }
}

// Events
sendBtn.addEventListener('click', () => sendMessage(chatInput.value));
chatInput.addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        sendMessage(chatInput.value);
    }
});

// Keyboard: quick-card Enter support
document.querySelectorAll('.qa-card[role="button"]').forEach(card => {
    card.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            card.click();
        }
    });
});

/* ═══════════════════════════════════════════
   QUICK ACTIONS
═══════════════════════════════════════════ */
function quickSend(text) {
    chatInput.value = text;
    sendMessage(text);
}

/* ═══════════════════════════════════════════
   LOOP ANALYSIS
═══════════════════════════════════════════ */
async function runLoopAnalysis() {
    const progress = document.getElementById('analysisProgress');
    const progText = document.getElementById('progressText');

    appendBubble('د ټولو زده کونکو اتوماتیک تحلیل پیل شو. مهرباني وکړئ انتظار وکړئ…', 'user');
    progress.classList.add('visible');
    progText.textContent = 'د تحلیل پروسه روانه ده… مهرباني وکړئ انتظار وکړئ.';
    setInputLocked(true);

    try {
        const fd = new FormData();
        fd.append('run_all_students_analysis', '1');

        const res = await fetch('groq.php', { method: 'POST', body: fd });

        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const result = await res.text();
        progress.classList.remove('visible');
        appendBubble(result || 'تحلیل بشپړ شو.', 'ai');
        toast('د تحلیل پروسه بریالیتوب سره بشپړه شوه ✅');

    } catch (err) {
        progress.classList.remove('visible');
        appendBubble('د تحلیل پروسه ناکامه شوه. د سرور لاګ وګورئ.', 'ai');
        toast('د تحلیل پروسه ناکامه شوه.', 'error');
        console.error('Analysis error:', err);
    } finally {
        setInputLocked(false);
        chatInput.focus();
    }
}

/* ═══════════════════════════════════════════
   CLEAR CHAT
═══════════════════════════════════════════ */
function clearChat() {
    // keep first welcome bubble only
    const bubbles = chatMessages.querySelectorAll('.bubble-row:not(:first-child)');
    bubbles.forEach(b => b.remove());
    toast('چټ پاک شو.');
}
</script>

</body>
</html>