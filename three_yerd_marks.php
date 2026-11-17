
<!DOCTYPE html>
<html lang="ps" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>TRANSCRIPT</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background: #e9ecef;
            padding: 16px;
            font-family: 'Noto Naskh Arabic', 'Tahoma', 'Segoe UI', system-ui, sans-serif;
        }

        .page {
            max-width: 210mm;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 20px 35px -12px rgba(0, 0, 0, 0.2);
            padding: 16px 12px;
            border: 1px solid #dee2e6;
            position: relative;
        }

        /* کانتینر تڼیو – پورته ښیې خوا */
        .action-buttons {
            position: absolute;
            top: 12px;
            left: 12px;
            direction: ltr;
            z-index: 100;
            display: flex;
            gap: 10px;
        }

        .btn-action {
            background: linear-gradient(135deg, #1e466e, #0f2c48);
            color: white;
            border: none;
            padding: 6px 14px;
            border-radius: 40px;
            font-family: inherit;
            font-weight: bold;
            cursor: pointer;
            box-shadow: 0 3px 8px rgba(0,0,0,0.2);
            transition: 0.2s;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .btn-action:hover {
            transform: scale(1.02);
            background: linear-gradient(135deg, #0f2c48, #091e32);
        }
        .btn-print {
            background: linear-gradient(135deg, #2c6e2c, #1e4a1e);
        }
        .btn-print:hover {
            background: linear-gradient(135deg, #1e4a1e, #0f2e0f);
        }
        
        /* د بیرته تګ تڼۍ – ځانګړی */
        .btn-back {
            background: linear-gradient(135deg, #6c757d, #495057);
        }
        .btn-back:hover {
            background: linear-gradient(135deg, #495057, #343a40);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        td, th {
            border: 1px solid #000;
            padding: 6px 4px;
            font-size: 11px;
            vertical-align: middle;
        }

        @media (max-width: 700px) {
            .page { padding: 8px; }
            td, th { padding: 4px 2px; font-size: 9px; }
            .subject-name { padding-right: 2px; }
            .photo { width: 80px; }
            .photo img { width: 45px; }
            .vertical { width: 18px; font-size: 9px; }
            .btn-action { padding: 4px 10px; font-size: 10px; }
            .modal-container { width: 95%; padding: 12px; }
            .subjects-editor input { width: 55px; font-size: 9px; }
        }

        .table-responsive {
            overflow-x: auto;
            margin: 6px 0;
        }

        .center { text-align: center; }
        .right { text-align: right; padding-right: 6px; }
        .bold { font-weight: 700; }

        .header td { border: none; padding: 8px 0; }
        .logo { width: 70px; height: auto; max-height: 78px; object-fit: contain; }
        .title { text-align: center; line-height: 1.5; font-size: 18px; font-weight: bold; color: #1e466e; }
        .transcript { color: #2c5a9e; font-size: 26px; font-weight: 800; letter-spacing: 1px; }

        .info td { padding: 5px 3px; }
        .photo { background-color: #f8f9fa; text-align: center; vertical-align: top; width: 90px; }
        /* انځور کوچنی شوی */
        .photo img { width: 55px; height: auto; margin-top: 5px; opacity: 0.8; }
        .vertical { writing-mode: vertical-rl; transform: rotate(180deg); text-align: center; font-weight: bold; background: #f1f3f5; width: 28px; }

        .subjects th { background-color: #f1f3f5; font-weight: bold; }
        .small td, .small th { padding: 5px; }
        .note { font-size: 10px; line-height: 1.6; background: #fef9e3; border-right: 3px solid #ffc107; padding: 8px; border-radius: 6px; }

        /* د چاپ سټایل */
        @media print {
            body {
                background: white;
                padding: 0;
                margin: 0;
            }
            .page {
                box-shadow: none;
                border-radius: 0;
                padding: 4px;
                max-width: 100%;
                margin: 0;
                position: static;
            }
            .action-buttons {
                display: none !important;
            }
            .modal-overlay {
                display: none !important;
            }
            .photo img {
                opacity: 0.3;
            }
            td, th {
                padding: 4px 2px;
            }
        }

        /* مودال سټایل */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.75);
            backdrop-filter: blur(3px);
            z-index: 2000;
            display: flex;
            justify-content: center;
            align-items: center;
            direction: rtl;
        }
        .modal-container {
            background: #fff;
            width: 90%;
            max-width: 1200px;
            max-height: 90%;
            overflow-y: auto;
            border-radius: 24px;
            padding: 20px;
            box-shadow: 0 25px 45px rgba(0,0,0,0.3);
            animation: fadeInUp 0.2s ease;
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px);}
            to { opacity: 1; transform: translateY(0);}
        }
        .modal-container h3 { text-align: center; margin-top: 0; margin-bottom: 20px; color: #1e466e; font-size: 1.5rem; }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }
        .form-field {
            display: flex;
            flex-direction: column;
            font-size: 12px;
        }
        .form-field label { font-weight: bold; margin-bottom: 5px; color: #2c3e66; }
        .form-field input { padding: 8px; border-radius: 12px; border: 1px solid #ced4da; background: #fff; }
        .form-field input:focus { border-color: #1e466e; outline: none; box-shadow: 0 0 0 2px rgba(30,70,110,0.2); }
        .subjects-editor { margin-top: 20px; border-top: 2px solid #e2e8f0; overflow-x: auto; }
        .subjects-editor table { min-width: 700px; }
        .subjects-editor th { background: #e9ecef; padding: 8px 4px; }
        .subjects-editor input { width: 70px; padding: 6px; border-radius: 8px; border: 1px solid #adb5bd; text-align: center; }
        .modal-actions { display: flex; justify-content: center; gap: 20px; margin-top: 30px; }
        .save-btn, .cancel-btn { border: none; padding: 10px 28px; border-radius: 40px; font-weight: bold; font-family: inherit; cursor: pointer; transition: 0.2s; font-size: 14px; }
        .save-btn { background: #1e7e34; color: white; }
        .save-btn:hover { background: #146c2b; transform: scale(1.02); }
        .cancel-btn { background: #6c757d; color: white; }
        .cancel-btn:hover { background: #565e64; }
    </style>
</head>
<body>

<div class="page">
    <!-- تڼۍ د پورته ښیې خوا کونج کې – درې تڼۍ اوس (ویرایش، چاپ، بیرته) -->
    <div class="action-buttons">
        <button class="btn-action" id="openEditModalBtn">✏️ ویرایش معلومات / نمرې / کالونه</button>
        <button class="btn-action btn-print" id="printBtn">🖨 چاپ سند</button>
        <button class="btn-action btn-back" id="backToStudentsBtn">🔙 بیرته students.php ته</button>
    </div>

    <!-- سرتیتر -->
    <table class="header">
        <tr>
            <td width="15%" class="center"><img src="logo.png" class="logo" alt="لوگو"></td>
            <td width="70%" class="title">
                د پوهنې وزارت<br>د پوهنې ریاست<br>د عالی لیسه<br>
                <div class="transcript">TRANSCRIPT</div>
            </td>
            <td width="15%" class="center"><img src="logo2.png" class="logo" alt="لوگو"></td>
        </tr>
    </table>

    <!-- اطلاعات محصل -->
    <table class="info">
        <tr>
            <td rowspan="11" class="photo">
                <img src="https://cdn-icons-png.flaticon.com/512/149/149071.png"><br>
                <div style="font-size:8px; line-height:1.3; padding:2px; text-align:center;">عکس</div>
            </td>
            <td width="30">ګڼه</td><td width="60" id="display_regNo">۱۲۳۴۵</td>
            <td width="90">نوم</td><td id="display_name">رحمت الله</td>
            <td class="vertical" rowspan="11">شهرت</td>
        </tr>
        <tr><td>تخلص</td><td id="display_lastName">رحماني</td><td>د پلار نوم</td><td id="display_fatherName">محمد نادر</td></tr>
        <tr><td>F/Name</td><td id="display_fatherEng">Mohammad Nadir</td><td>د نیکه نوم</td><td id="display_gfatherName">محمد اسماعیل</td></tr>
        <tr><td>د اصلی کلي</td><td id="display_village">کندهار</td><td>د اوسني کلي</td><td id="display_currentVillage">کابل</td></tr>
        <tr><td>د زیږون کال</td><td id="display_birthYear">۱۳۸۵</td><td>د تذکرې نمبر</td><td id="display_tazkira">۱۲۳۴۵۶۷۸۹</td></tr>
        <tr><td>ولسوالی</td><td id="display_district">نږدې ولسوالی</td><td>ولایت</td><td id="display_province">کابل</td></tr>
        <tr><td>ښوونځی</td><td id="display_school">عالی لیسه امام ابوحنیفه</td><td>ټولګی</td><td id="display_class">۱۲ مه</td></tr>
        <tr><td>درجه</td><td id="display_rank">لومړی</td><td>نتیجه</td><td id="display_finalResult">ممتاز</td></tr>
        <tr><td>عمومی اوسط</td><td id="display_overallAvg">۸۵.۴</td><td>درجه بندی</td><td id="display_overallGrade">ب</td></td>
        <tr><td>کال</td><td id="display_currentYear">۱۴۰۴</td><td>مجموعه</td><td id="display_totalMarks">--</td></tr>
    </table>

    <!-- جدول مضامین -->
    <div class="table-responsive">
        <table class="subjects" id="subjectsTable">
            <thead id="dynamicHeader"></thead>
            <tbody id="subjectsBody"></tbody>
        </table>
    </div>

    <!-- دوه کوچني جدولونه -->
    <div style="display: flex; flex-wrap: wrap; gap: 12px; margin-top: 8px;">
        <div style="flex: 1.5; min-width: 180px;">
            <table class="small" id="semesterTable">
                <thead><tr><th colspan="4">د څلور نیمه میاشتو ازموینو نتیجه</th></tr>
                <tr><th>کال</th><th>کلنی نمره</th><th>اوسط</th><th>درجه</th></tr></thead>
                <tbody id="semesterBody"></tbody>
            </table>
        </div>
        <div style="flex: 1; min-width: 160px;">
            <table class="small">
                <thead><tr><th colspan="5">د حاضری ضوابط</th></tr>
                <tr><th>حاضری</th><th>غیری حاضر</th><th>ناروغ</th><th>رخصت</th><th>نتیجه</th></tr></thead>
                <tbody><tr><td id="attendancePresent">۱۹۰</td><td id="attendanceAbsent">۵</td><td id="attendanceSick">۳</td><td id="attendanceLeave">۲</td><td id="attendanceResult">ښه</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- جدول درجه بندی + یادداشت -->
    <div style="display: flex; flex-wrap: wrap; gap: 12px; margin-top: 8px;">
        <div style="flex: 1.4;">
            <table class="small">
                <tr><th>درجه</th><th>فیصدی</th><th>پایله</th></tr>
                <tr><td>الف</td><td>۹۰ - ۱۰۰</td><td>عالی</td></tr>
                <tr><td>ب</td><td>۷۵ - ۸۹</td><td>ډیر ښه</td></tr>
                <tr><td>ج</td><td>۶۰ - ۷۴</td><td>ښه</td></tr>
                <tr><td>د</td><td>۵۰ - ۵۹</td><td>قبول</td></tr>
                <tr><td>هـ</td><td>۰ - ۴۹</td><td>ناکام</td></tr>
            </table>
        </div>
        <div style="flex: 1;">
            <div class="note">د زده کونکی درجه بندی د درې کلنو نمرو، څلور نیمه میاشتو ازموینو، کلنی اوسط او وروستی پایلو پر بنسټ ټاکل کیږي.</div>
        </div>
    </div>

    <!-- امضاگان -->
    <table class="footer" style="margin-top: 16px;">
        <tr><td class="center">د ټولګی نگران</td><td class="center">سرښوونکی</td><td class="center">تدریسی مدیر</td><td class="center">د ښوونځی مدیر</td></tr>
    </table>
</div>

<script>
    (function() {
        // ---------- لیست مضامین ----------
        const SUBJECTS = [
            "تفسیر شریف", "حدیث شریف", "فقه", "پښتو", "دری", "انګلیسی", "ریاضی", "فزیک", "کیمیا", "بیولوژی", "جیولوژی", "تاریخ", "جغرافیه", "ساینس", "کمپیوټر"
        ];

        // ---------- دینامیک کالونه ----------
        let dynamicYears = {
            year10: "۱۴۰۲",
            year11: "۱۴۰۳",
            year12: "۱۴۰۴"
        };

        // ---------- د محصل معلومات ----------
        let student = {
            regNo: "۱۲۳۴۵", name: "رحمت الله", lastName: "رحماني", fatherName: "محمد نادر", fatherEng: "Mohammad Nadir",
            gfatherName: "محمد اسماعیل", village: "کندهار", currentVillage: "کابل", birthYear: "۱۳۸۵", tazkira: "۱۲۳۴۵۶۷۸۹",
            district: "نږدې ولسوالی", province: "کابل", school: "عالی لیسه امام ابوحنیفه", className: "۱۲ مه", rank: "لومړی",
            attendance: { present: 190, absent: 5, sick: 3, leave: 2, result: "ښه" },
            marks: {}
        };

        function initDefaultMarks() {
            let m = {};
            for (let i = 0; i < SUBJECTS.length; i++) {
                m[i] = { tenth: 78, eleventh: 82, midterm: 75, annual: 80, resultExam: 88, finalTwelfth: 85 };
            }
            m[0] = { tenth: 85, eleventh: 88, midterm: 90, annual: 92, resultExam: 94, finalTwelfth: 91 };
            m[3] = { tenth: 70, eleventh: 75, midterm: 80, annual: 78, resultExam: 82, finalTwelfth: 79 };
            return m;
        }
        student.marks = initDefaultMarks();

        function getGrade(percent) {
            if (percent >= 90) return "الف";
            if (percent >= 75) return "ب";
            if (percent >= 60) return "ج";
            if (percent >= 50) return "د";
            return "هـ";
        }

        function computeTotalAndAvg(marksObj) {
            let vals = [marksObj.tenth, marksObj.eleventh, marksObj.midterm, marksObj.annual, marksObj.resultExam, marksObj.finalTwelfth];
            let nums = vals.map(v => (v !== "" && !isNaN(parseFloat(v))) ? parseFloat(v) : 0);
            let total = nums.reduce((a,b)=>a+b,0);
            let avg = total / 6;
            return { total, avg };
        }

        // رندر هدر جدول
        function renderTableHeader() {
            const thead = document.getElementById("dynamicHeader");
            thead.innerHTML = `
                <tr>
                    <th rowspan="2">ګڼه</th>
                    <th rowspan="2" width="180">مضمونونه</th>
                    <th colspan="1">${dynamicYears.year10}</th>
                    <th colspan="1">${dynamicYears.year11}</th>
                    <th colspan="4">${dynamicYears.year12}</th>
                    <th rowspan="2">مجموعه</th>
                    <th rowspan="2">اوسط</th>
                    <th rowspan="2">درجه</th>
                </tr>
                <tr>
                    <th class="year-head">لسم ټولګی</th>
                    <th class="year-head">یوولسم ټولګی</th>
                    <th class="year-head">څلور نیم میاشتی</th>
                    <th class="year-head">کلنی</th>
                    <th class="year-head">پایله</th>
                    <th class="year-head">دولسم ټولګی</th>
                </tr>
            `;
        }

        function renderAll() {
            renderTableHeader();

            document.getElementById("display_regNo").innerText = student.regNo;
            document.getElementById("display_name").innerText = student.name;
            document.getElementById("display_lastName").innerText = student.lastName;
            document.getElementById("display_fatherName").innerText = student.fatherName;
            document.getElementById("display_fatherEng").innerText = student.fatherEng;
            document.getElementById("display_gfatherName").innerText = student.gfatherName;
            document.getElementById("display_village").innerText = student.village;
            document.getElementById("display_currentVillage").innerText = student.currentVillage;
            document.getElementById("display_birthYear").innerText = student.birthYear;
            document.getElementById("display_tazkira").innerText = student.tazkira;
            document.getElementById("display_district").innerText = student.district;
            document.getElementById("display_province").innerText = student.province;
            document.getElementById("display_school").innerText = student.school;
            document.getElementById("display_class").innerText = student.className;
            document.getElementById("display_rank").innerText = student.rank;
            document.getElementById("display_currentYear").innerText = dynamicYears.year12;
            document.getElementById("attendancePresent").innerText = student.attendance.present;
            document.getElementById("attendanceAbsent").innerText = student.attendance.absent;
            document.getElementById("attendanceSick").innerText = student.attendance.sick;
            document.getElementById("attendanceLeave").innerText = student.attendance.leave;
            document.getElementById("attendanceResult").innerText = student.attendance.result;

            let tbody = document.getElementById("subjectsBody");
            tbody.innerHTML = "";
            let grandTotalAll = 0, gradeSum = 0;
            for (let i = 0; i < SUBJECTS.length; i++) {
                let m = student.marks[i];
                let { total, avg } = computeTotalAndAvg(m);
                let gradeLetter = getGrade(avg);
                grandTotalAll += total;
                gradeSum += avg;
                let row = tbody.insertRow();
                row.insertCell(0).className = "center"; row.insertCell(0).innerText = i+1;
                row.insertCell(1).className = "subject-name"; row.insertCell(1).innerText = SUBJECTS[i];
                row.insertCell(2).innerText = (m.tenth !== "" && m.tenth!==0) ? m.tenth : "—";
                row.insertCell(3).innerText = (m.eleventh !== "" && m.eleventh!==0) ? m.eleventh : "—";
                row.insertCell(4).innerText = (m.midterm !== "" && m.midterm!==0) ? m.midterm : "—";
                row.insertCell(5).innerText = (m.annual !== "" && m.annual!==0) ? m.annual : "—";
                row.insertCell(6).innerText = (m.resultExam !== "" && m.resultExam!==0) ? m.resultExam : "—";
                row.insertCell(7).innerText = (m.finalTwelfth !== "" && m.finalTwelfth!==0) ? m.finalTwelfth : "—";
                row.insertCell(8).innerText = total;
                row.insertCell(9).innerText = avg.toFixed(1);
                row.insertCell(10).innerText = gradeLetter;
            }

            let subjectCount = SUBJECTS.length;
            let overallAvg = gradeSum / subjectCount;
            let overallGradeLetter = getGrade(overallAvg);
            let totalSumAll = grandTotalAll;
            let finalAvgAll = (grandTotalAll / (subjectCount * 6)).toFixed(1);
            document.getElementById("display_totalMarks").innerText = totalSumAll;
            document.getElementById("display_overallAvg").innerText = finalAvgAll;
            document.getElementById("display_overallGrade").innerText = overallGradeLetter;
            document.getElementById("display_finalResult").innerText = parseFloat(finalAvgAll) >= 50 ? "مقبول" : "ناکام";

            // د څلور نیمه میاشتو جدول
            let year10list=[], year11list=[], year12list=[];
            for(let i=0;i<SUBJECTS.length;i++){
                let m = student.marks[i];
                if(!isNaN(parseFloat(m.tenth))) year10list.push(parseFloat(m.tenth));
                if(!isNaN(parseFloat(m.eleventh))) year11list.push(parseFloat(m.eleventh));
                if(!isNaN(parseFloat(m.finalTwelfth))) year12list.push(parseFloat(m.finalTwelfth));
            }
            let sum10 = year10list.reduce((a,b)=>a+b,0);
            let sum11 = year11list.reduce((a,b)=>a+b,0);
            let sum12 = year12list.reduce((a,b)=>a+b,0);
            let avg10 = year10list.length ? (sum10/year10list.length).toFixed(1) : 0;
            let avg11 = year11list.length ? (sum11/year11list.length).toFixed(1) : 0;
            let avg12 = year12list.length ? (sum12/year12list.length).toFixed(1) : 0;

            let semesterBody = document.getElementById("semesterBody");
            semesterBody.innerHTML = `
                <tr><td>${dynamicYears.year10}</td><td>${sum10}</td><td>${avg10}</td><td>${getGrade(parseFloat(avg10))}</td></tr>
                <tr><td>${dynamicYears.year11}</td><td>${sum11}</td><td>${avg11}</td><td>${getGrade(parseFloat(avg11))}</td></tr>
                <tr><td>${dynamicYears.year12}</td><td>${sum12}</td><td>${avg12}</td><td>${getGrade(parseFloat(avg12))}</td></tr>
            `;
        }

        // ---------- مودال ویرایش ----------
        let modal = null;
        function buildModal() {
            let overlay = document.createElement('div');
            overlay.className = 'modal-overlay';
            overlay.style.display = 'none';
            overlay.innerHTML = `
                <div class="modal-container">
                    <h3>📝 سمون د محصل معلوماتو، نمرې او کالونو</h3>
                    <div class="form-grid" id="editStudentFields"></div>
                    <div style="background:#f0f4fa; padding:12px; border-radius:16px; margin-bottom:16px;">
                        <h4 style="margin:0 0 8px 0">🔁 د کالونو بدلول (لسم، یوولسم، دولسم)</h4>
                        <div class="form-grid" id="editYearsFields"></div>
                    </div>
                    <div class="subjects-editor">
                        <h4>نمرې د مضمونونو</h4>
                        <table id="marksEditorTable">
                            <thead><tr><th>مضمون</th><th>لسم ټولګی</th><th>یوولسم ټولګی</th><th>څلورنیم میاشتنی</th><th>کلنی</th><th>پایله</th><th>دولسم ټولګی</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div class="modal-actions">
                        <button class="save-btn" id="modalSaveBtn">💾 ذخیره او تازه کول</button>
                        <button class="cancel-btn" id="modalCancelBtn">❌ لغوه</button>
                    </div>
                </div>
            `;
            document.body.appendChild(overlay);
            return overlay;
        }

        function openModal() {
            if (!modal) modal = buildModal();
            let fieldsDiv = modal.querySelector("#editStudentFields");
            fieldsDiv.innerHTML = "";
            const infoFields = [
                "regNo","name","lastName","fatherName","fatherEng","gfatherName","village","currentVillage",
                "birthYear","tazkira","district","province","school","className","rank"
            ];
            const labels = {
                regNo:"ګڼه", name:"نوم", lastName:"تخلص", fatherName:"د پلار نوم", fatherEng:"F/Name", gfatherName:"د نیکه نوم",
                village:"د اصلی کلي", currentVillage:"د اوسني کلي", birthYear:"د زیږون کال", tazkira:"د تذکرې نمبر",
                district:"ولسوالی", province:"ولایت", school:"ښوونځی", className:"ټولګی", rank:"درجه"
            };
            infoFields.forEach(fid => {
                let val = student[fid] || "";
                let div = document.createElement("div"); div.className = "form-field";
                div.innerHTML = `<label>${labels[fid]}</label><input type="text" id="edit_${fid}" value="${escapeHtml(val)}">`;
                fieldsDiv.appendChild(div);
            });
            // حاضری
            ["present","absent","sick","leave"].forEach(att => {
                let div = document.createElement("div"); div.className = "form-field";
                let label = att==="present"?"حاضری": att==="absent"?"غیر حاضر": att==="sick"?"ناروغ":"رخصت";
                div.innerHTML = `<label>${label}</label><input type="number" id="edit_${att}" value="${student.attendance[att]}">`;
                fieldsDiv.appendChild(div);
            });

            let yearsDiv = modal.querySelector("#editYearsFields");
            yearsDiv.innerHTML = `
                <div class="form-field"><label>کال د لسم ټولګي</label><input type="text" id="edit_year10" value="${dynamicYears.year10}"></div>
                <div class="form-field"><label>کال د یوولسم ټولګي</label><input type="text" id="edit_year11" value="${dynamicYears.year11}"></div>
                <div class="form-field"><label>کال د دولسم ټولګي</label><input type="text" id="edit_year12" value="${dynamicYears.year12}"></div>
            `;

            let marksTbody = modal.querySelector("#marksEditorTable tbody");
            marksTbody.innerHTML = "";
            for (let i = 0; i < SUBJECTS.length; i++) {
                let m = student.marks[i];
                let row = marksTbody.insertRow();
                row.insertCell(0).innerText = SUBJECTS[i];
                row.insertCell(1).innerHTML = `<input type="number" class="mark-tenth" data-idx="${i}" value="${m.tenth}">`;
                row.insertCell(2).innerHTML = `<input type="number" class="mark-eleventh" data-idx="${i}" value="${m.eleventh}">`;
                row.insertCell(3).innerHTML = `<input type="number" class="mark-midterm" data-idx="${i}" value="${m.midterm}">`;
                row.insertCell(4).innerHTML = `<input type="number" class="mark-annual" data-idx="${i}" value="${m.annual}">`;
                row.insertCell(5).innerHTML = `<input type="number" class="mark-resultExam" data-idx="${i}" value="${m.resultExam}">`;
                row.insertCell(6).innerHTML = `<input type="number" class="mark-final" data-idx="${i}" value="${m.finalTwelfth}">`;
            }

            modal.style.display = "flex";

            const saveBtn = modal.querySelector("#modalSaveBtn");
            const cancelBtn = modal.querySelector("#modalCancelBtn");
            const newSave = saveBtn.cloneNode(true);
            saveBtn.parentNode.replaceChild(newSave, saveBtn);
            const newCancel = cancelBtn.cloneNode(true);
            cancelBtn.parentNode.replaceChild(newCancel, cancelBtn);

            newSave.addEventListener("click", () => {
                infoFields.forEach(fid => {
                    let inp = document.getElementById(`edit_${fid}`);
                    if(inp) student[fid] = inp.value;
                });
                student.attendance.present = parseInt(document.getElementById("edit_present")?.value) || 0;
                student.attendance.absent = parseInt(document.getElementById("edit_absent")?.value) || 0;
                student.attendance.sick = parseInt(document.getElementById("edit_sick")?.value) || 0;
                student.attendance.leave = parseInt(document.getElementById("edit_leave")?.value) || 0;
                student.attendance.result = (student.attendance.present > 80) ? "ښه" : "مناسب";

                let newYear10 = document.getElementById("edit_year10")?.value.trim() || "۱۴۰۲";
                let newYear11 = document.getElementById("edit_year11")?.value.trim() || "۱۴۰۳";
                let newYear12 = document.getElementById("edit_year12")?.value.trim() || "۱۴۰۴";
                dynamicYears.year10 = newYear10;
                dynamicYears.year11 = newYear11;
                dynamicYears.year12 = newYear12;

                for (let i = 0; i < SUBJECTS.length; i++) {
                    let tenth = parseFloat(document.querySelector(`.mark-tenth[data-idx="${i}"]`)?.value) || 0;
                    let eleventh = parseFloat(document.querySelector(`.mark-eleventh[data-idx="${i}"]`)?.value) || 0;
                    let mid = parseFloat(document.querySelector(`.mark-midterm[data-idx="${i}"]`)?.value) || 0;
                    let ann = parseFloat(document.querySelector(`.mark-annual[data-idx="${i}"]`)?.value) || 0;
                    let res = parseFloat(document.querySelector(`.mark-resultExam[data-idx="${i}"]`)?.value) || 0;
                    let fin = parseFloat(document.querySelector(`.mark-final[data-idx="${i}"]`)?.value) || 0;
                    student.marks[i] = { tenth, eleventh, midterm: mid, annual: ann, resultExam: res, finalTwelfth: fin };
                }
                renderAll();
                modal.style.display = "none";
            });
            newCancel.addEventListener("click", () => { modal.style.display = "none"; });
        }

        function escapeHtml(str) { return String(str).replace(/[&<>]/g, m => m==='&'? '&amp;': m==='<'? '&lt;': '&gt;'); }

        function printTranscript() {
            window.print();
        }

        document.addEventListener("DOMContentLoaded", () => {
            const editBtn = document.getElementById("openEditModalBtn");
            if (editBtn) editBtn.addEventListener("click", openModal);
            const printBtn = document.getElementById("printBtn");
            if (printBtn) printBtn.addEventListener("click", printTranscript);
            
            // د بیرته تګ تڼۍ
            const backBtn = document.getElementById("backToStudentsBtn");
            if (backBtn) {
                backBtn.addEventListener("click", () => {
                    window.location.href = "students.php";
                });
            }
            
            renderAll();
        });
    })();
</script>
</body>
</html>