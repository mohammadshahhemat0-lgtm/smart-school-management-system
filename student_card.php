
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>ډینامیک سوانح کارت - د زده کوونکي بشپړ ریکارډ</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Noto Naskh Arabic', 'Segoe UI', Arial, sans-serif;
        }

        body {
            background: #d9e2ec;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            flex-direction: column;
            padding: 30px;
        }

        /* BUTTONS & DYNAMIC TOOLS */
        .controls {
            margin-bottom: 20px;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            justify-content: center;
        }

        .controls button {
            background: #2f6fb2;
            color: white;
            border: none;
            padding: 12px 28px;
            font-size: 18px;
            border-radius: 10px;
            cursor: pointer;
            transition: 0.3s;
            box-shadow: 0 2px 6px rgba(0,0,0,0.2);
        }

        .controls button:hover {
            background: #184b83;
            transform: scale(1.02);
        }

        .edit-btn {
            background: #27ae60;
        }
        .edit-btn:hover {
            background: #1e8449;
        }

        /* A4 BOOK */
        .book {
            perspective: 2500px;
            margin-bottom: 20px;
        }

        .a4 {
            width: 794px;
            height: 1123px;
            position: relative;
            transform-style: preserve-3d;
            transition: 1s;
            box-shadow: 0 20px 35px rgba(0,0,0,0.3);
            border-radius: 8px;
        }

        .a4.flip {
            transform: rotateY(180deg);
        }

        .side {
            position: absolute;
            width: 100%;
            height: 100%;
            background: white;
            border: 2px solid #333;
            backface-visibility: hidden;
            overflow-y: auto;
            overflow-x: hidden;
            border-radius: 8px;
        }

        .back {
            transform: rotateY(180deg);
        }

        .page {
            padding: 14px;
        }

        /* HEADER STYLES (exactly as original) */
        .top-header {
            position: relative;
            text-align: center;
            margin-bottom: 12px;
        }

        .top-bar {
            background: #2f6fb2;
            color: white;
            font-size: 30px;
            font-weight: bold;
            padding: 12px;
            border-radius: 50px;
        }

        .ribbon {
            width: 220px;
            margin: 10px auto;
            background: #2f6fb2;
            color: white;
            padding: 8px;
            font-size: 24px;
            font-weight: bold;
            border-radius: 40px;
        }

        .header-text {
            color: #2f6fb2;
            font-size: 30px;
            line-height: 52px;
            font-weight: bold;
        }

        .logo {
            position: absolute;
            top: 15px;
            width: 90px;
            height: 90px;
            border-radius: 50%;
            border: 2px solid #2f6fb2;
            overflow: hidden;
            background: white;
        }

        .logo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .logo-left { left: 10px; }
        .logo-right { right: 10px; }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        td {
            border: 1px solid #444;
            padding: 5px;
            height: 38px;
            font-size: 18px;
            vertical-align: middle;
        }

        .label {
            width: 29%;
            color: #2f6fb2;
            font-weight: bold;
        }

        .arrow {
            width: 5%;
            text-align: center;
            color: #2f6fb2;
            font-size: 24px;
            font-weight: bold;
        }

        .value {
            width: 36%;
            background: #fef9e6;
        }

        .photo {
            width: 30%;
            text-align: center;
            background: #f4f9ff;
        }

        .photo img {
            max-width: 100px;
            max-height: 110px;
            border-radius: 12px;
            border: 1px solid #2f6fb2;
            object-fit: cover;
        }

        .bottom-table {
            margin-top: 15px;
        }

        .bottom-title {
            color: #2f6fb2;
            font-weight: bold;
            text-align: center;
            font-size: 20px;
        }

        .footer {
            margin-top: 10px;
            border: 1px solid #444;
            text-align: center;
            padding: 10px;
            color: #2f6fb2;
            font-size: 20px;
            font-weight: bold;
            background: #eef3fc;
        }

        /* BACK PAGE */
        .back-title {
            background: #2f6fb2;
            color: white;
            text-align: center;
            padding: 12px;
            font-size: 30px;
            font-weight: bold;
        }

        .back-table td {
            border: 1px solid #444;
            text-align: center;
            height: 33px;
            font-size: 16px;
        }

        .subject {
            width: 170px;
            color: #2f6fb2;
            font-weight: bold;
            background: #f0f7ff;
        }
        .number {
            width: 45px;
            background: #f9f2e0;
        }
        .year {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            color: #2f6fb2;
            font-weight: bold;
            height: 80px;
            background: #e9f0f9;
        }
        .vertical-text {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            color: #2f6fb2;
            font-weight: bold;
            width: 55px;
            font-size: 16px;
            background: #e9ecef;
        }
        .rotate {
            position: relative;
            height: 80px;
        }
        .rotate span {
            position: absolute;
            transform: rotate(-35deg);
            top: 25px;
            right: 5px;
            color: #2f6fb2;
            font-weight: bold;
            white-space: nowrap;
        }

        /* MODAL DYNAMIC FORM */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.7);
            justify-content: center;
            align-items: center;
            direction: rtl;
        }

        .modal-content {
            background: #fff;
            width: 90%;
            max-width: 800px;
            max-height: 85vh;
            border-radius: 28px;
            padding: 20px;
            overflow-y: auto;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
            border-top: 8px solid #2f6fb2;
        }

        .modal-content h2 {
            color: #2f6fb2;
            border-bottom: 2px solid #2f6fb2;
            padding-bottom: 8px;
            margin-bottom: 20px;
            text-align: center;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 20px;
        }

        .form-field {
            display: flex;
            flex-direction: column;
        }

        .form-field label {
            font-weight: bold;
            color: #1f4e7a;
            margin-bottom: 4px;
            font-size: 14px;
        }

        .form-field input, .form-field select {
            padding: 8px;
            border-radius: 12px;
            border: 1px solid #ccc;
            font-size: 14px;
        }

        .grades-section {
            margin-top: 20px;
            border-top: 2px dashed #2f6fb2;
            padding-top: 15px;
        }

        .grades-table {
            width: 100%;
            font-size: 12px;
            overflow-x: auto;
            display: block;
        }

        .grades-table th, .grades-table td {
            border: 1px solid #aaa;
            padding: 5px;
            text-align: center;
            font-size: 12px;
        }

        .modal-buttons {
            display: flex;
            justify-content: left;
            gap: 12px;
            margin-top: 20px;
        }

        .modal-buttons button {
            padding: 10px 22px;
            border: none;
            border-radius: 30px;
            cursor: pointer;
            font-weight: bold;
        }

        .save-btn { background: #2f6fb2; color: white; }
        .close-btn { background: #7f8c8d; color: white; }

        @media (max-width: 850px) {
            .a4 { transform: scale(0.75); transform-origin: center; margin: -60px 0; }
            .controls button { padding: 8px 16px; font-size: 14px; }
            body { padding: 10px; }
        }
    </style>
</head>
<body>

<div class="controls">
    <button onclick="frontSide()">📄 لومړی مخ</button>
    <button onclick="backSide()">📑 دوهم مخ</button>
    <button class="edit-btn" id="openModalBtn">✏️ تعدیل / ډینامیک معلومات</button>
   <a href="students.php" class="btn btn-gradient text-white px-4 py-2 rounded-pill shadow-lg">
    بیرته د زده کونکو لیست 
</a>
     <!-- this styleww is the student styke for  -->
<style>
.btn-gradient{
    background: linear-gradient(45deg, #4e73df, #224abe);
    border: none;
    text-decoration: none;
    display: inline-block;
    transition: 0.3s;
}
.btn-gradient:hover{
    transform: translateY(-2px);
    opacity: 0.9;
    color: white;
}
</style>


<div class="book">
    <div class="a4" id="card">
        <!-- FRONT SIDE -->
        <div class="side front">
            <div class="page">
                <div class="top-header">
                    <div class="logo logo-left">
                        <img id="leftLogoImg" src="https://upload.wikimedia.org/wikipedia/commons/thumb/8/8c/Ministry_of_Education_Afghanistan_logo.png/240px-Ministry_of_Education_Afghanistan_logo.png" alt="ministry">
                    </div>
                    <div class="logo logo-right">
                        <img id="rightLogoImg" src="https://upload.wikimedia.org/wikipedia/commons/thumb/9/9a/Emblem_of_Afghanistan_%282021%E2%80%93present%29.svg/240px-Emblem_of_Afghanistan_%282021%E2%80%93present%29.svg.png" alt="emblem">
                    </div>
                    <div class="top-bar">د افغانستان اسلامي امارت</div>
                    <div class="ribbon">پوهنې وزارت</div>
                    <div class="header-text">خوست ولایت د پوهنې ریاست<br>نورالقلم خصوصي لیسه</div>
                </div>

                <table id="frontInfoTable">
                    <tr><td class="photo" rowspan="14" id="photoCell"><img id="studentPhoto" src="https://cdn-icons-png.flaticon.com/512/3135/3135715.png" alt="عکس"></td>
                        <td class="value" id="studentName">_______</td><td class="arrow">⬅</td><td class="label">د زده کوونکي نوم</td></tr>
                    <tr><td class="value" id="fatherName">_______</td><td class="arrow">⬅</td><td class="label">د زده کوونکي پلار نوم</td></tr>
                    <tr><td class="value" id="grandName">_______</td><td class="arrow">⬅</td><td class="label">د زده کوونکي نیکه نوم</td></tr>
                    <tr><td class="value" id="birthYear">_______</td><td class="arrow">⬅</td><td class="label">د زیږېدو کال</td></tr>
                    <tr><td class="value" id="fatherJob">_______</td><td class="arrow">⬅</td><td class="label">د پلار کسب</td></tr>
                    <tr><td class="value" id="address">_______</td><td class="arrow">⬅</td><td class="label">اصلي او فعلي ځای</td></tr>
                    <tr><td class="value" id="motherTongue">_______</td><td class="arrow">⬅</td><td class="label">مورني ژبه</td></tr>
                    <tr><td class="value" id="tazkira">_______</td><td class="arrow">⬅</td><td class="label">تذکرې نمره</td></tr>
                    <tr><td class="value" id="fatherLang">_______</td><td class="arrow">⬅</td><td class="label">د پلار ژبه</td></tr>
                    <tr><td class="value" id="basicMark">_______</td><td class="arrow">⬅</td><td class="label">اساس نمره</td></tr>
                    <tr><td class="value" id="gradeLevel">_______</td><td class="arrow">⬅</td><td class="label">تحصیلي درجه</td></tr>
                    <tr><td class="value" id="wali">_______</td><td class="arrow">⬅</td><td class="label">ولی</td></tr>
                    <tr><td class="value" id="entryExit">_______</td><td class="arrow">⬅</td><td class="label">شاملیدل او وتل</td></tr>
                </table>

                <table class="bottom-table" id="bottomDetailsTable">
                    <tr><td class="bottom-title">شاملیدل</td><td class="bottom-title">وتل</td><td class="bottom-title">نږدې خپلوان</td></tr>
                    <tr><td id="entryDate">نېټه: ___</td><td id="exitDate">نېټه: ___</td><td id="relativeBrother">ورور: ___</td></tr>
                    <tr><td id="entryLetterMark">د مکتوب نمره: ___</td><td id="exitLetterMark">د مکتوب نمره: ___</td><td id="relativeUncle">تره: ___</td></tr>
                    <tr><td id="entryClassMark">ټولګي نمره: ___</td><td id="exitClassMark">ټولګي نمره: ___</td><td id="relativeMama">ماما: ___</td></tr>
                    <tr><td id="entryReason">سبب: ___</td><td id="exitPenalty">جریمه: ___</td><td id="relativeCousinPaternal">د تره زوی: ___</td></tr>
                    <tr><td></td><td></td><td id="relativeCousinMaternal">د ماما زوی: ___</td></tr>
                </table>
                <div class="footer" id="healthStatusFooter">د زده کوونکي روغتیایي حالت فعلاً ښه دی</div>
            </div>
        </div>

        <!-- BACK SIDE (GRADES TABLE) -->
        <div class="side back">
            <div class="back-title">د زده کوونکي سوانح کارت</div>
            <table class="back-table" id="gradesTable">
                <tr>
                    <td class="number">ګڼه</td>
                    <td class="rotate" colspan="2"><span>ټولګي او کالونه</span></td>
                    <td class="year">پای</td>
                    <td class="year">ټولګی</td><td class="year">ټولګی</td><td class="year">ټولګی</td>
                    <td class="year">ټولګی</td><td class="year">ټولګی</td><td class="year">ټولګی</td>
                    <td class="year">کتبي</td>
                </tr>
                <!-- 12 subjects rows + vertical text rowspan -->
                <tr id="subj1"><td class="number">۱</td><td class="subject">قران او تجوید</td><td class="vertical-text" rowspan="18">د ښوونځي رئیس<br>د عمومي ارزیابۍ<br>له مخې امضا کوي</td>
                    <td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj2"><td class="number">۲</td><td class="subject">عقاید</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj3"><td class="number">۳</td><td class="subject">تفسیر شریف</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj4"><td class="number">۴</td><td class="subject">پښتو ژبه</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj5"><td class="number">۵</td><td class="subject">دوهمه ژبه</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj6"><td class="number">۶</td><td class="subject">عربي</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj7"><td class="number">۷</td><td class="subject">ریاضي</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj8"><td class="number">۸</td><td class="subject">فزیک</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj9"><td class="number">۹</td><td class="subject">کیمیا</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj10"><td class="number">۱۰</td><td class="subject">بیولوژي</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj11"><td class="number">۱۱</td><td class="subject">جیولوژي</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr id="subj12"><td class="number">۱۲</td><td class="subject">تاریخ</td><td class="g-pay">-</td><td class="g1">-</td><td class="g2">-</td><td class="g3">-</td><td class="g4">-</td><td class="g5">-</td><td class="g6">-</td><td class="g-katbi">-</td></tr>
                <tr class="empty"><td colspan="10"></td></tr>
                <tr class="empty"><td colspan="10"></td></tr>
                <tr class="empty"><td colspan="10"></td></tr>
                <tr class="empty"><td colspan="10"></td></tr>
            </table>
        </div>
    </div>
</div>

<!-- DYNAMIC MODAL -->
<div id="dataModal" class="modal">
    <div class="modal-content">
        <h2>✏️ د سوانح کارت بشپړ ترمیم (ډینامیک)</h2>
        <form id="dynamicForm">
            <div class="form-grid">
                <div class="form-field"><label>د زده کوونکي نوم</label><input type="text" id="edit_studentName" placeholder="بشپړ نوم"></div>
                <div class="form-field"><label>د پلار نوم</label><input type="text" id="edit_fatherName"></div>
                <div class="form-field"><label>د نیکه نوم</label><input type="text" id="edit_grandName"></div>
                <div class="form-field"><label>د زیږېدو کال</label><input type="text" id="edit_birthYear"></div>
                <div class="form-field"><label>د پلار کسب</label><input type="text" id="edit_fatherJob"></div>
                <div class="form-field"><label>اصلي او فعلي ځای</label><input type="text" id="edit_address"></div>
                <div class="form-field"><label>مورني ژبه</label><input type="text" id="edit_motherTongue"></div>
                <div class="form-field"><label>تذکرې نمره</label><input type="text" id="edit_tazkira"></div>
                <div class="form-field"><label>د پلار ژبه</label><input type="text" id="edit_fatherLang"></div>
                <div class="form-field"><label>اساس نمره</label><input type="text" id="edit_basicMark"></div>
                <div class="form-field"><label>تحصیلي درجه</label><input type="text" id="edit_gradeLevel"></div>
                <div class="form-field"><label>ولی</label><input type="text" id="edit_wali"></div>
                <div class="form-field"><label>شاملیدل او وتل (یادښت)</label><input type="text" id="edit_entryExit"></div>
                <div class="form-field"><label>روغتیایي حالت</label><input type="text" id="edit_health" value="د زده کوونکي روغتیایي حالت فعلاً ښه دی"></div>
                <div class="form-field"><label>د زده کوونکي انځور (URL)</label><input type="text" id="edit_photoUrl" placeholder="https://..."></div>
            </div>
            <h3>📌 شاملیدل / وتل / خپلوان</h3>
            <div class="form-grid">
                <div class="form-field"><label>د شاملیدو نېټه</label><input id="edit_entryDate"></div>
                <div class="form-field"><label>د وتلو نېټه</label><input id="edit_exitDate"></div>
                <div class="form-field"><label>شاملیدو مکتوب نمره</label><input id="edit_entryLetterMark"></div>
                <div class="form-field"><label>وتلو مکتوب نمره</label><input id="edit_exitLetterMark"></div>
                <div class="form-field"><label>شاملیدو ټولګي نمره</label><input id="edit_entryClassMark"></div>
                <div class="form-field"><label>وتلو ټولګي نمره</label><input id="edit_exitClassMark"></div>
                <div class="form-field"><label>د شاملیدو سبب</label><input id="edit_entryReason"></div>
                <div class="form-field"><label>جریمه (وتل)</label><input id="edit_exitPenalty"></div>
                <div class="form-field"><label>ورور</label><input id="edit_relBrother"></div>
                <div class="form-field"><label>تره</label><input id="edit_relUncle"></div>
                <div class="form-field"><label>ماما</label><input id="edit_relMama"></div>
                <div class="form-field"><label>د تره زوی</label><input id="edit_relCousinP"></div>
                <div class="form-field"><label>د ماما زوی</label><input id="edit_relCousinM"></div>
            </div>
            <div class="grades-section">
                <h3>📊 د مضامینو نمرې (پای + شپږ ټولګي + کتبي)</h3>
                <div class="grades-table" id="gradesInputContainer"></div>
            </div>
            <div class="modal-buttons">
                <button type="button" class="save-btn" id="saveDataBtn">💾 ذخیره او تازه کول</button>
                <button type="button" class="close-btn" id="closeModalBtn">تړل</button>
            </div>
        </form>
    </div>
</div>

<script>
    // ----------  ډینامیک مکمل کنټرولر ----------
    const subjectsList = [
        "قران او تجوید","عقاید","تفسیر شریف","لومړۍ ژبه","دوهمه ژبه","عربي",
        "ریاضي","فزیک","کیمیا","بیولوژي","جیولوژي","تاریخ"
    ];
    
    let currentGradesData = []; // each: [pay, g1,g2,g3,g4,g5,g6, katbi]
    
    // Initialize grade data from existing table
    function loadGradesFromDOM() {
        let gradesArray = [];
        for(let i=1; i<=12; i++) {
            let row = document.getElementById(`subj${i}`);
            if(row) {
                let cells = row.querySelectorAll('td');
                let gradeCells = [];
                if(i===1) {
                    // first row index: after subject and vertical-text, grade cells start at index 3
                    for(let c=3; c<cells.length && gradeCells.length<8; c++) gradeCells.push(cells[c].innerText);
                } else {
                    // other rows: subject is second cell (index1), then grades start at index2
                    for(let c=2; c<cells.length && gradeCells.length<8; c++) gradeCells.push(cells[c].innerText);
                }
                while(gradeCells.length<8) gradeCells.push('-');
                gradesArray.push(gradeCells);
            } else { gradesArray.push(['-','-','-','-','-','-','-','-']); }
        }
        return gradesArray;
    }
    
    function saveGradesToDOM(gradesArray) {
        for(let i=1; i<=12; i++) {
            let row = document.getElementById(`subj${i}`);
            if(row) {
                let cells = row.querySelectorAll('td');
                if(i===1) {
                    for(let idx=0; idx<8; idx++) {
                        if(cells[3+idx]) cells[3+idx].innerText = gradesArray[i-1][idx] || '-';
                    }
                } else {
                    for(let idx=0; idx<8; idx++) {
                        if(cells[2+idx]) cells[2+idx].innerText = gradesArray[i-1][idx] || '-';
                    }
                }
            }
        }
    }
    
    // Fill modal grades editor dynamically
    function buildGradesEditor(currentGrades) {
        let container = document.getElementById('gradesInputContainer');
        container.innerHTML = '';
        let table = document.createElement('table');
        table.style.width='100%'; table.style.borderCollapse='collapse';
        let thead = table.insertRow();
        thead.insertCell().outerHTML = '<th>مضمون</th><th>پای</th><th>ټولګی۱</th><th>ټولګی۲</th><th>ټولګی۳</th><th>ټولګی۴</th><th>ټولګی۵</th><th>ټولګی۶</th><th>کتبي</th>';
        for(let s=0; s<subjectsList.length; s++) {
            let row = table.insertRow();
            let subjCell = row.insertCell();
            subjCell.innerText = subjectsList[s];
            subjCell.style.fontWeight='bold';
            for(let g=0; g<8; g++) {
                let cell = row.insertCell();
                let input = document.createElement('input');
                input.type = 'text';
                input.size = 6;
                input.value = currentGrades[s][g] !== '-' ? currentGrades[s][g] : '';
                input.placeholder = 'نمره';
                input.style.width='55px';
                input.dataset.subj = s;
                input.dataset.col = g;
                cell.appendChild(input);
            }
        }
        container.appendChild(table);
    }
    
    function collectGradesFromEditor() {
        let newGrades = [];
        let inputs = document.querySelectorAll('#gradesInputContainer input');
        let rows = subjectsList.length;
        for(let i=0; i<rows; i++) {
            let rowGrades = [];
            for(let c=0; c<8; c++) {
                let val = '';
                inputs.forEach(inp => {
                    if(parseInt(inp.dataset.subj)===i && parseInt(inp.dataset.col)===c) val = inp.value.trim();
                });
                rowGrades.push(val === '' ? '-' : val);
            }
            newGrades.push(rowGrades);
        }
        return newGrades;
    }
    
    // جمع آوری اطلاعات از فرم و آپدیت کارت
    function updateAllCardFromForm() {
        // Front page fields
        document.getElementById('studentName').innerText = document.getElementById('edit_studentName').value || '_______';
        document.getElementById('fatherName').innerText = document.getElementById('edit_fatherName').value || '_______';
        document.getElementById('grandName').innerText = document.getElementById('edit_grandName').value || '_______';
        document.getElementById('birthYear').innerText = document.getElementById('edit_birthYear').value || '_______';
        document.getElementById('fatherJob').innerText = document.getElementById('edit_fatherJob').value || '_______';
        document.getElementById('address').innerText = document.getElementById('edit_address').value || '_______';
        document.getElementById('motherTongue').innerText = document.getElementById('edit_motherTongue').value || '_______';
        document.getElementById('tazkira').innerText = document.getElementById('edit_tazkira').value || '_______';
        document.getElementById('fatherLang').innerText = document.getElementById('edit_fatherLang').value || '_______';
        document.getElementById('basicMark').innerText = document.getElementById('edit_basicMark').value || '_______';
        document.getElementById('gradeLevel').innerText = document.getElementById('edit_gradeLevel').value || '_______';
        document.getElementById('wali').innerText = document.getElementById('edit_wali').value || '_______';
        document.getElementById('entryExit').innerText = document.getElementById('edit_entryExit').value || '_______';
        document.getElementById('healthStatusFooter').innerText = document.getElementById('edit_health').value || 'د زده کوونکي روغتیایي حالت فعلاً ښه دی';
        
        let photoUrl = document.getElementById('edit_photoUrl').value;
        if(photoUrl) document.getElementById('studentPhoto').src = photoUrl;
        
        // bottom details
        document.getElementById('entryDate').innerHTML = `نېټه: ${document.getElementById('edit_entryDate').value || '___'}`;
        document.getElementById('exitDate').innerHTML = `نېټه: ${document.getElementById('edit_exitDate').value || '___'}`;
        document.getElementById('entryLetterMark').innerHTML = `د مکتوب نمره: ${document.getElementById('edit_entryLetterMark').value || '___'}`;
        document.getElementById('exitLetterMark').innerHTML = `د مکتوب نمره: ${document.getElementById('edit_exitLetterMark').value || '___'}`;
        document.getElementById('entryClassMark').innerHTML = `ټولګي نمره: ${document.getElementById('edit_entryClassMark').value || '___'}`;
        document.getElementById('exitClassMark').innerHTML = `ټولګي نمره: ${document.getElementById('edit_exitClassMark').value || '___'}`;
        document.getElementById('entryReason').innerHTML = `سبب: ${document.getElementById('edit_entryReason').value || '___'}`;
        document.getElementById('exitPenalty').innerHTML = `جریمه: ${document.getElementById('edit_exitPenalty').value || '___'}`;
        document.getElementById('relativeBrother').innerHTML = `ورور: ${document.getElementById('edit_relBrother').value || '___'}`;
        document.getElementById('relativeUncle').innerHTML = `تره: ${document.getElementById('edit_relUncle').value || '___'}`;
        document.getElementById('relativeMama').innerHTML = `ماما: ${document.getElementById('edit_relMama').value || '___'}`;
        document.getElementById('relativeCousinPaternal').innerHTML = `د تره زوی: ${document.getElementById('edit_relCousinP').value || '___'}`;
        document.getElementById('relativeCousinMaternal').innerHTML = `د ماما زوی: ${document.getElementById('edit_relCousinM').value || '___'}`;
        
        // save grades
        let updatedGrades = collectGradesFromEditor();
        saveGradesToDOM(updatedGrades);
        currentGradesData = updatedGrades;
        
        // Save to localStorage
        saveToLocalStorage();
    }
    
    function loadFormDataFromCard() {
        document.getElementById('edit_studentName').value = document.getElementById('studentName').innerText.replace('_______','');
        document.getElementById('edit_fatherName').value = document.getElementById('fatherName').innerText;
        document.getElementById('edit_grandName').value = document.getElementById('grandName').innerText;
        document.getElementById('edit_birthYear').value = document.getElementById('birthYear').innerText;
        document.getElementById('edit_fatherJob').value = document.getElementById('fatherJob').innerText;
        document.getElementById('edit_address').value = document.getElementById('address').innerText;
        document.getElementById('edit_motherTongue').value = document.getElementById('motherTongue').innerText;
        document.getElementById('edit_tazkira').value = document.getElementById('tazkira').innerText;
        document.getElementById('edit_fatherLang').value = document.getElementById('fatherLang').innerText;
        document.getElementById('edit_basicMark').value = document.getElementById('basicMark').innerText;
        document.getElementById('edit_gradeLevel').value = document.getElementById('gradeLevel').innerText;
        document.getElementById('edit_wali').value = document.getElementById('wali').innerText;
        document.getElementById('edit_entryExit').value = document.getElementById('entryExit').innerText;
        document.getElementById('edit_health').value = document.getElementById('healthStatusFooter').innerText;
        let photoSrc = document.getElementById('studentPhoto').src;
        if(photoSrc && !photoSrc.includes('placeholder')) document.getElementById('edit_photoUrl').value = photoSrc;
        
        // bottom fields parse
        let getVal = (el) => el.innerText.split(':')[1]?.trim() || '';
        document.getElementById('edit_entryDate').value = getVal(document.getElementById('entryDate'));
        document.getElementById('edit_exitDate').value = getVal(document.getElementById('exitDate'));
        document.getElementById('edit_entryLetterMark').value = getVal(document.getElementById('entryLetterMark'));
        document.getElementById('edit_exitLetterMark').value = getVal(document.getElementById('exitLetterMark'));
        document.getElementById('edit_entryClassMark').value = getVal(document.getElementById('entryClassMark'));
        document.getElementById('edit_exitClassMark').value = getVal(document.getElementById('exitClassMark'));
        document.getElementById('edit_entryReason').value = getVal(document.getElementById('entryReason'));
        document.getElementById('edit_exitPenalty').value = getVal(document.getElementById('exitPenalty'));
        document.getElementById('edit_relBrother').value = getVal(document.getElementById('relativeBrother'));
        document.getElementById('edit_relUncle').value = getVal(document.getElementById('relativeUncle'));
        document.getElementById('edit_relMama').value = getVal(document.getElementById('relativeMama'));
        document.getElementById('edit_relCousinP').value = getVal(document.getElementById('relativeCousinPaternal'));
        document.getElementById('edit_relCousinM').value = getVal(document.getElementById('relativeCousinMaternal'));
        
        currentGradesData = loadGradesFromDOM();
        buildGradesEditor(currentGradesData);
    }
    
    function saveToLocalStorage() {
        let allData = {
            personal: {
                studentName: document.getElementById('studentName').innerText,
                fatherName: document.getElementById('fatherName').innerText,
                grandName: document.getElementById('grandName').innerText,
                birthYear: document.getElementById('birthYear').innerText,
                fatherJob: document.getElementById('fatherJob').innerText,
                address: document.getElementById('address').innerText,
                motherTongue: document.getElementById('motherTongue').innerText,
                tazkira: document.getElementById('tazkira').innerText,
                fatherLang: document.getElementById('fatherLang').innerText,
                basicMark: document.getElementById('basicMark').innerText,
                gradeLevel: document.getElementById('gradeLevel').innerText,
                wali: document.getElementById('wali').innerText,
                entryExit: document.getElementById('entryExit').innerText,
                health: document.getElementById('healthStatusFooter').innerText,
                photo: document.getElementById('studentPhoto').src
            },
            bottom: {
                entryDate: document.getElementById('entryDate').innerText,
                exitDate: document.getElementById('exitDate').innerText,
                entryLetterMark: document.getElementById('entryLetterMark').innerText,
                exitLetterMark: document.getElementById('exitLetterMark').innerText,
                entryClassMark: document.getElementById('entryClassMark').innerText,
                exitClassMark: document.getElementById('exitClassMark').innerText,
                entryReason: document.getElementById('entryReason').innerText,
                exitPenalty: document.getElementById('exitPenalty').innerText,
                relatives: {
                    brother: document.getElementById('relativeBrother').innerText,
                    uncle: document.getElementById('relativeUncle').innerText,
                    mama: document.getElementById('relativeMama').innerText,
                    cousinP: document.getElementById('relativeCousinPaternal').innerText,
                    cousinM: document.getElementById('relativeCousinMaternal').innerText
                }
            },
            grades: currentGradesData
        };
        localStorage.setItem('studentDynamicCard', JSON.stringify(allData));
    }
    
    function loadFromLocalStorage() {
        let saved = localStorage.getItem('studentDynamicCard');
        if(saved) {
            try {
                let data = JSON.parse(saved);
                document.getElementById('studentName').innerText = data.personal.studentName;
                document.getElementById('fatherName').innerText = data.personal.fatherName;
                document.getElementById('grandName').innerText = data.personal.grandName;
                document.getElementById('birthYear').innerText = data.personal.birthYear;
                document.getElementById('fatherJob').innerText = data.personal.fatherJob;
                document.getElementById('address').innerText = data.personal.address;
                document.getElementById('motherTongue').innerText = data.personal.motherTongue;
                document.getElementById('tazkira').innerText = data.personal.tazkira;
                document.getElementById('fatherLang').innerText = data.personal.fatherLang;
                document.getElementById('basicMark').innerText = data.personal.basicMark;
                document.getElementById('gradeLevel').innerText = data.personal.gradeLevel;
                document.getElementById('wali').innerText = data.personal.wali;
                document.getElementById('entryExit').innerText = data.personal.entryExit;
                document.getElementById('healthStatusFooter').innerText = data.personal.health;
                if(data.personal.photo) document.getElementById('studentPhoto').src = data.personal.photo;
                document.getElementById('entryDate').innerHTML = data.bottom.entryDate;
                document.getElementById('exitDate').innerHTML = data.bottom.exitDate;
                document.getElementById('entryLetterMark').innerHTML = data.bottom.entryLetterMark;
                document.getElementById('exitLetterMark').innerHTML = data.bottom.exitLetterMark;
                document.getElementById('entryClassMark').innerHTML = data.bottom.entryClassMark;
                document.getElementById('exitClassMark').innerHTML = data.bottom.exitClassMark;
                document.getElementById('entryReason').innerHTML = data.bottom.entryReason;
                document.getElementById('exitPenalty').innerHTML = data.bottom.exitPenalty;
                document.getElementById('relativeBrother').innerHTML = data.bottom.relatives.brother;
                document.getElementById('relativeUncle').innerHTML = data.bottom.relatives.uncle;
                document.getElementById('relativeMama').innerHTML = data.bottom.relatives.mama;
                document.getElementById('relativeCousinPaternal').innerHTML = data.bottom.relatives.cousinP;
                document.getElementById('relativeCousinMaternal').innerHTML = data.bottom.relatives.cousinM;
                if(data.grades) { saveGradesToDOM(data.grades); currentGradesData = data.grades; }
                else { currentGradesData = loadGradesFromDOM(); }
                return;
            } catch(e) {}
        }
        // default demo data sample dynamic
        let demoGrades = Array(12).fill().map(() => ['۸۵','۹۰','۸۸','۹۲','۷۹','۸۴','۸۷','۹۱']);
        saveGradesToDOM(demoGrades);
        currentGradesData = demoGrades;
    }
    
    // modal handling
    const modal = document.getElementById('dataModal');
    document.getElementById('openModalBtn').onclick = () => {
        loadFormDataFromCard();
        modal.style.display = 'flex';
    };
    document.getElementById('closeModalBtn').onclick = () => modal.style.display = 'none';
    document.getElementById('saveDataBtn').onclick = () => {
        updateAllCardFromForm();
        modal.style.display = 'none';
    };
    window.onclick = (e) => { if(e.target === modal) modal.style.display = 'none'; };
    
    // flip functions
    const cardDiv = document.getElementById('card');
    window.frontSide = () => cardDiv.classList.remove('flip');
    window.backSide = () => cardDiv.classList.add('flip');
    
    // initialize: load saved or default
    loadFromLocalStorage();
    // ensure any missing grades editor is coherent
    currentGradesData = loadGradesFromDOM();
    // additional sync for photo input default
    if(!document.getElementById('studentPhoto').src.includes('http')) document.getElementById('studentPhoto').src = "https://cdn-icons-png.flaticon.com/512/3135/3135715.png";
    // initial save to localStorage after load
    window.addEventListener('beforeunload', () => saveToLocalStorage());
    setTimeout(() => saveToLocalStorage(), 500);
</script>
</body>
</html>