<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="referrer" content="no-referrer">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0d4649">
<title>ติดตามคิวของฉัน · PDH QFlow</title>
<link rel="icon" type="image/x-icon" href="{{ asset('ui/brand/favicon.ico') }}">
<link rel="apple-touch-icon" href="{{ asset('ui/brand/pdh-icon-180.png') }}">
<style>
  :root { --ink:#123142; --muted:#536b77; --line:#dbe5e7; --accent:#067266; --pale:#e3f5ef; --bg:#f4f7f8; --warn:#fff3dd; }
  * { box-sizing: border-box; }
  body { margin:0; min-height:100vh; background:linear-gradient(180deg,#0d4649 0 232px,var(--bg) 232px); color:var(--ink);
         font: 16px/1.6 "Noto Sans Thai","Sarabun","Leelawadee UI",Tahoma,sans-serif; }
  .wrap { max-width: 520px; margin: 0 auto; padding: 20px 16px 40px; }
  header { display:flex; align-items:center; gap:12px; color:#fff; padding: 6px 4px 18px; }
  header img { width:52px; height:52px; border-radius:14px; background:#fff; padding:2px; display:block; }
  header b { display:block; font-size:20px; line-height:1.2; }
  header b i { color:#89efd1; font-style:normal; }
  header small { display:block; color:#c7e6e4; font-size:13px; margin-top:2px; }
  .card { background:#fff; border-radius:20px; box-shadow:0 10px 30px #0b2b3a1a; padding: 26px 22px; }
  .kicker { color:var(--accent); font-weight:700; font-size:14px; letter-spacing:.06em; margin:0 0 4px; }
  .number { font-size: clamp(48px, 15vw, 76px); font-weight:800; letter-spacing:-.02em; line-height:1.1; color:var(--accent); margin:0; }
  .badge { display:inline-flex; align-items:center; gap:8px; margin:10px 0 4px; font-weight:700; padding:7px 14px; border-radius:99px; background:var(--pale); color:var(--accent); font-size:15px; }
  .badge::before { content:""; width:8px; height:8px; border-radius:50%; background:currentColor; }
  .badge.called { background:#e0efff; color:#1c5790; }
  .badge.done { background:var(--pale); color:var(--accent); }
  .badge.off { background:#fee9e8; color:#a02b21; }
  .badge.booked { background:#e5ecff; color:#2c4d9e; }
  .badge.wait { background:#fff0d8; color:#904c13; }
  .meta { margin-top:16px; border-top:1px solid var(--line); }
  .row { display:flex; justify-content:space-between; gap:16px; padding:11px 0; border-bottom:1px solid var(--line); font-size:15px; }
  .row span { color:var(--muted); flex:none; }
  .row b { text-align:right; }
  .stats { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:16px; }
  .stat { background:var(--bg); border:1px solid var(--line); border-radius:14px; padding:12px 14px; }
  .stat small { display:block; color:var(--muted); font-size:12.5px; }
  .stat b { font-size:26px; line-height:1.3; display:block; }
  .note { margin:16px 0 0; color:var(--muted); font-size:13px; }
  .bar { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-top:18px; }
  .bar small { color:var(--muted); font-size:13px; }
  button { font:inherit; border:0; border-radius:12px; padding:11px 18px; background:var(--accent); color:#fff; font-weight:700; cursor:pointer; }
  button:active { transform:translateY(1px); }
  .error { text-align:center; padding:18px 0; }
  .error b { display:block; font-size:22px; margin-bottom:6px; }
  .hidden { display:none; }
  footer { text-align:center; color:var(--muted); font-size:12px; margin-top:22px; }
  @media (prefers-color-scheme: dark) {
    body { background:linear-gradient(180deg,#0a3034 0 232px,#0a1b25 232px); color:#eff7f7; }
    .card { background:#142c39; box-shadow:none; }
    .row span,.stat small,.note,.bar small,footer { color:#a7bcc5; }
    .stat { background:#0f2531; border-color:#294653; }
    .row { border-color:#294653; }
    .meta { border-color:#294653; }
  }
</style>
</head>
<body>
<div class="wrap">
  <header>
    <img src="{{ asset('ui/brand/pdh-logo-256.png') }}" alt="ตราโรงพยาบาลปลวกแดง" width="52" height="52">
    <div><b>PDH <i>QFlow</i></b><small>โรงพยาบาลปลวกแดง · ติดตามคิวผู้ป่วย</small></div>
  </header>

  <main class="card" aria-live="polite">
    <p class="kicker">ติดตามคิวของฉัน</p>
    <section id="loading">กำลังโหลดสถานะคิว…</section>
    <section id="error" class="error hidden"></section>
    <section id="ticket" class="hidden">
      <h1 class="number" id="number">—</h1>
      <span class="badge" id="badge">—</span>
      <div class="meta">
        <div class="row"><span>วันที่นัด</span><b id="date">—</b></div>
        <div class="row"><span>ช่วงเวลา</span><b id="window">—</b></div>
        <div class="row"><span>จุดบริการ</span><b id="point">—</b></div>
        <div class="row"><span>ห้อง / ชั้น / อาคาร</span><b id="room">—</b></div>
        <div class="row" id="hisRow"><span>คิว HIS (HIMPRO)</span><b id="his">—</b></div>
      </div>
      <div class="stats">
        <div class="stat"><small>คิวก่อนหน้า</small><b id="ahead">—</b></div>
        <div class="stat"><small>กำลังเรียก</small><b id="called">—</b></div>
      </div>
      <p class="note">หน้านี้แสดงเฉพาะเลขคิวและสถานะ ไม่มีชื่อหรือ HN · กรุณาเก็บลิงก์/QR นี้เป็นความลับ</p>
      <div class="bar">
        <small id="updated">—</small>
        <button type="button" id="refresh">อัปเดตสถานะ</button>
      </div>
    </section>
  </main>
  <footer>PDH QFlow · โรงพยาบาลปลวกแดง จังหวัดระยอง</footer>
</div>

<script>
(function () {
  var token = @json($token);
  var endpoint = @json(url('/api/v1/track'));
  var states = {
    BOOKED: ['จองคิวแล้ว', 'booked'],
    ISSUED: ['ออกคิวแล้ว', 'wait'],
    WAITING_FOR_SLOT: ['รอถึงช่วงเวลา', 'wait'],
    WAITING: ['รอเรียกคิว', 'wait'],
    CALLED: ['ถึงคิวของคุณแล้ว', 'called'],
    IN_SERVICE: ['กำลังรับบริการ', 'called'],
    ON_HOLD: ['พักคิว', 'wait'],
    SKIPPED: ['ข้ามคิว', 'off'],
    COMPLETED: ['เสร็จสิ้น', 'done'],
    TRANSFERRED: ['ส่งต่อแล้ว', 'done'],
    NO_SHOW: ['ไม่มาตามนัด', 'off'],
    CANCELLED: ['ยกเลิกแล้ว', 'off']
  };
  var $ = function (id) { return document.getElementById(id); };
  function ws(v) { return String(v == null ? '' : v).replace(/\s+/g, ' ').trim(); }
  function thaiDate(d) {
    if (!d) return '—';
    try { return new Date(d + 'T12:00:00+07:00').toLocaleDateString('th-TH', {day:'numeric', month:'long', year:'numeric', timeZone:'Asia/Bangkok'}); }
    catch (e) { return d; }
  }
  function showError(message) {
    $('loading').classList.add('hidden'); $('ticket').classList.add('hidden');
    $('error').classList.remove('hidden'); $('error').textContent = message;
  }
  async function load() {
    try {
      var res = await fetch(endpoint + '/' + token, {headers: {Accept: 'application/json'}, cache: 'no-store'});
      if (!res.ok) {
      if (res.status === 404) { showError('ลิงก์นี้ใช้ได้เฉพาะวันนัด หรือหมดอายุ/ถูกยกเลิก กรุณาติดต่อเจ้าหน้าที่'); }
        else { showError('ยังไม่สามารถโหลดสถานะได้ กรุณาลองใหม่อีกครั้ง'); }
        return;
      }
      var d = await res.json();
      $('loading').classList.add('hidden'); $('error').classList.add('hidden'); $('ticket').classList.remove('hidden');
      $('number').textContent = ws(d.number);
      var st = states[d.state] || [d.state, ''];
      $('badge').textContent = st[0];
      $('badge').className = 'badge ' + st[1];
      $('date').textContent = thaiDate(d.date);
      $('window').textContent = d.start ? ((d.start || '').slice(0,5) + ' – ' + (d.end || '').slice(0,5) + ' น.') : '—';
      $('point').textContent = ws(d.point) || '—';
      $('room').textContent = [d.floor ? 'ชั้น ' + d.floor : '', d.building, d.room].filter(Boolean).join(' · ') || '—';
      if (d.his_queue) {
        $('hisRow').classList.remove('hidden');
        $('his').textContent = 'คิว ' + d.his_queue + (d.his_oqueue_status ? ' · สถานะ ' + d.his_oqueue_status : '');
      } else { $('hisRow').classList.add('hidden'); }
      $('ahead').textContent = d.ahead == null ? '—' : d.ahead;
      $('called').textContent = d.called || '—';
      $('updated').textContent = 'อัปเดตล่าสุด ' + new Date(d.updated * 1000).toLocaleTimeString('th-TH', {hour:'2-digit', minute:'2-digit', second:'2-digit', timeZone:'Asia/Bangkok'}) + ' น.';
    } catch (err) {
      showError('ขาดการเชื่อมต่อ กรุณาลองใหม่อีกครั้ง');
    }
  }
  $('refresh').addEventListener('click', load);
  load();
  setInterval(load, 10000);
})();
</script>
</body>
</html>
