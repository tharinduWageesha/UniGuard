<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>UniGuard Security | University of Colombo</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
    body { min-height: 100vh; background: #f8fafc; color: #0f172a; display: flex; flex-direction: column; }
    .top { background: #0f172a; color: #fff; padding: 28px 24px; border-bottom: 3px solid #1d4ed8; }
    .top-inner { max-width: 980px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }
    .brand h1 { font-size: 1.5rem; font-weight: 800; letter-spacing: -0.02em; }
    .brand p { font-size: 0.85rem; color: #94a3b8; margin-top: 4px; }
    .badge { font-size: 0.75rem; font-weight: 600; color: #bfdbfe; background: rgba(29, 78, 216, 0.25); border: 1px solid rgba(96, 165, 250, 0.35); padding: 6px 12px; border-radius: 6px; }
    main { max-width: 980px; width: 100%; margin: 32px auto; padding: 0 24px; flex: 1; }
    .section-title { font-size: 0.8rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.06em; margin: 24px 0 12px; }
    .section-title:first-child { margin-top: 0; }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px; }
    .card { display: flex; flex-direction: column; justify-content: space-between; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px 20px; text-decoration: none; color: inherit; transition: border-color 0.15s, background 0.15s; }
    .card:hover { border-color: #1d4ed8; background: #f8fbff; }
    .card h2 { font-size: 1rem; font-weight: 700; color: #0f172a; }
    .card p { font-size: 0.82rem; color: #64748b; margin-top: 5px; line-height: 1.45; }
    .card span { margin-top: 14px; font-size: 0.8rem; font-weight: 600; color: #1d4ed8; }
    footer { border-top: 1px solid #e2e8f0; background: #fff; padding: 16px 24px; text-align: center; font-size: 0.78rem; color: #64748b; }
  </style>
</head>
<body>
  <header class="top">
    <div class="top-inner">
      <div class="brand">
        <h1>UniGuard Security Management System</h1>
        <p>University of Colombo, Sri Lanka &bull; Marshal Office &amp; Campus Security Division</p>
      </div>
      <div class="badge">College House &bull; 94 Cumaratunga Munidasa Mw, Colombo 03</div>
    </div>
  </header>

  <main>
    <div class="section-title">Security Operations</div>
    <div class="grid">
      <a class="card" href="/Uniguard/FrontEnd/Member1/cso/loginPage.html">
        <div><h2>Chief Security Officer (CSO)</h2><p>Campus-wide command, OIC/JSO management, critical incidents, and automated reports.</p></div>
        <span>Open CSO Portal &rarr;</span>
      </a>
      <a class="card" href="/Uniguard/FrontEnd/Member1/oic/loginPage.html">
        <div><h2>Officer in Charge (OIC)</h2><p>Sector operations, JSO task assignment, incident reviews, visitor &amp; night vehicle passes.</p></div>
        <span>Open OIC Portal &rarr;</span>
      </a>
      <a class="card" href="/Uniguard/FrontEnd/Member1/jso/loginPage.html">
        <div><h2>Junior Security Officer (JSO)</h2><p>Gate barcode scanner, visitor entry/exit, night vehicle checks, and lost &amp; found.</p></div>
        <span>Open JSO Portal &rarr;</span>
      </a>
    </div>

    <div class="section-title">University Community &amp; Administration</div>
    <div class="grid">
      <a class="card" href="/Uniguard/FrontEnd/Member%202/UniversityManagement/Login/login.html">
        <div><h2>University Management</h2><p>Student &amp; staff registration, visitor approvals, campus events, and executive reports.</p></div>
        <span>Open Management Portal &rarr;</span>
      </a>
      <a class="card" href="/Uniguard/FrontEnd/Member3/admin/loginPage.html">
        <div><h2>System Admin</h2><p>Account management, Email/SMS gateway settings, and database backup &amp; restore.</p></div>
        <span>Open Admin Portal &rarr;</span>
      </a>
      <a class="card" href="/Uniguard/FrontEnd/Member3/student/loginPage.html">
        <div><h2>Student Portal</h2><p>Vehicle &amp; night passes, lost &amp; found reports, and campus emergency contacts.</p></div>
        <span>Open Student Portal &rarr;</span>
      </a>
      <a class="card" href="/Uniguard/FrontEnd/Member3/staff/loginPage.html">
        <div><h2>Staff Portal</h2><p>Vehicle &amp; night passes, lost &amp; found reports, and campus emergency contacts.</p></div>
        <span>Open Staff Portal &rarr;</span>
      </a>
      <a class="card" href="/Uniguard/FrontEnd/Member%202/Visitor/Login/login.html">
        <div><h2>Visitor Portal</h2><p>Request campus visitor passes, track approval status, and view issued gate passes.</p></div>
        <span>Open Visitor Portal &rarr;</span>
      </a>
      <a class="card" href="/Uniguard/FrontEnd/Member%204/login.html">
        <div><h2>Help Centre / Support</h2><p>Support ticket resolution, FAQ management, and user assistance portal.</p></div>
        <span>Open Support Portal &rarr;</span>
      </a>
    </div>
  </main>

  <footer>
    UniGuard Security Management System &bull; University of Colombo, Sri Lanka &bull; Marshal Office Hotline: +94 11 255 9906
  </footer>
</body>
</html>
