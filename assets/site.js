// Birgunj All Stars Fan Club — public page behaviour.
// Everything here runs in the visitor's browser only. Real member accounts,
// polls and predictions live in the PHP/MySQL app (index.php).
(function () {
  'use strict';

  var year = new Date().getFullYear();
  document.getElementById('year').textContent = year;
  var cy=document.getElementById('card-year'); if(cy) cy.textContent = year;

  /* ---- mobile menu ---- */
  var menuBtn = document.querySelector('.menu-btn');
  var nav = document.getElementById('main-nav');
  menuBtn.addEventListener('click', function () {
    var open = nav.classList.toggle('open');
    menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  nav.addEventListener('click', function (e) {
    if (e.target.tagName === 'A') {
      nav.classList.remove('open');
      menuBtn.setAttribute('aria-expanded', 'false');
    }
  });

  /* ---- language switch (headings + hero; full translations in languages/*.php) ---- */
  var dict = {
    en: {
      nav_notes: 'Community notes', nav_matches: 'Match centre', nav_meet: 'Meet offline',
      nav_poll: 'Fan poll', nav_about: 'About', nav_join: 'Join the fan club',
      hero_eyebrow: 'BIRGUNJ BATA, BIRGUNJ KAI LAGI',
      hero_title: 'One city. One passion. One family.',
      hero_sub: 'A community built around Birgunj pride, sport and shared culture — for fans at home, and for everyone carrying Birgunj in their heart from far away.',
      hero_join: 'Join the fan club', hero_read: 'Read community notes',
      notes_title: 'Community notes', matches_title: 'Match centre',
      meet_title: 'More than a screen', poll_title: 'Have your say',
      join_title: 'Become a member'
    },
    ne: {
      nav_notes: 'समुदायका नोटहरू', nav_matches: 'खेलहरू', nav_meet: 'भेटघाट',
      nav_poll: 'फ्यान पोल', nav_about: 'हाम्रो बारेमा', nav_join: 'फ्यान क्लबमा जोडिनुहोस्',
      hero_eyebrow: 'वीरगञ्जबाट, वीरगञ्जकै लागि',
      hero_title: 'एउटै सहर। एउटै जोश। एउटै परिवार।',
      hero_sub: 'वीरगञ्जको गौरव, खेल र संस्कृतिको साझा समुदाय — घरमा हुने फ्यानहरूका लागि, र टाढाबाट वीरगञ्जलाई मनमा बोकेर हिँड्ने सबैका लागि।',
      hero_join: 'फ्यान क्लबमा जोडिनुहोस्', hero_read: 'समुदायका नोटहरू पढ्नुहोस्',
      notes_title: 'समुदायका नोटहरू', matches_title: 'खेलहरू',
      meet_title: 'स्क्रिनभन्दा बढी', poll_title: 'तपाईंको मत',
      join_title: 'सदस्य बन्नुहोस्'
    },
    bho: {
      nav_notes: 'समाचार', nav_matches: 'मैच', nav_meet: 'कार्यक्रम',
      nav_poll: 'फैन पोल', nav_about: 'हमनी के बारे में', nav_join: 'फैन क्लब से जुड़ीं',
      hero_eyebrow: 'बीरगंज से, बीरगंज खातिर',
      hero_title: 'हमार शहर, हमार शान!',
      hero_sub: 'बीरगंज के गर्व, खेल आ संस्कृति के साझा परिवार — घर के फैन खातिर, आ दूर से बीरगंज के दिल में रखे वाला सब खातिर।',
      hero_join: 'फैन क्लब से जुड़ीं', hero_read: 'समाचार पढ़ीं',
      notes_title: 'समाचार', matches_title: 'मैच',
      meet_title: 'स्क्रीन से बढ़के', poll_title: 'रउआ के राय',
      join_title: 'सदस्य बनीं'
    },
    mai: {
      nav_notes: 'समाचार', nav_matches: 'मैच', nav_meet: 'कार्यक्रम',
      nav_poll: 'फैन पोल', nav_about: 'हमर परिचय', nav_join: 'फैन क्लबमे जुड़ू',
      hero_eyebrow: 'बीरगंजसँ, बीरगंजक लेल',
      hero_title: 'हमर शहर, हमर गौरव!',
      hero_sub: 'बीरगंजक गौरव, खेल आ संस्कृतिक साझा समुदाय — घरक फैनक लेल, आ दूरसँ बीरगंजके हृदयमे रखनेिहार सभक लेल।',
      hero_join: 'फैन क्लबमे जुड़ू', hero_read: 'समाचार पढ़ू',
      notes_title: 'समाचार', matches_title: 'मैच',
      meet_title: 'स्क्रीनसँ बेसी', poll_title: 'अहाँक मत',
      join_title: 'सदस्य बनू'
    }
  };

  function setLang(code) {
    if (!dict[code]) code = 'en';
    document.documentElement.lang = code === 'en' ? 'en' : 'ne';
    document.querySelectorAll('[data-i18n]').forEach(function (el) {
      var key = el.getAttribute('data-i18n');
      if (dict[code][key]) el.textContent = dict[code][key];
    });
    document.querySelectorAll('[data-lang]').forEach(function (el) {
      el.classList.toggle('on', el.getAttribute('data-lang') === code);
    });
    try { localStorage.setItem('bfc-lang', code); } catch (e) {}
  }
  document.querySelectorAll('[data-lang]').forEach(function (el) {
    el.addEventListener('click', function () { setLang(el.getAttribute('data-lang')); });
  });
  var savedLang = null;
  try { savedLang = localStorage.getItem('bfc-lang'); } catch (e) {}
  if (savedLang && savedLang !== 'en') setLang(savedLang);

  /* ---- fan poll (counted on this device only) ---- */
  var pollLabels = [
    'Sathi haru sanga ko mahaul',
    'Last-minute goal ko excitement',
    'Birgunj ko khana ra culture'
  ];
  var pollBox = document.getElementById('poll-options');
  var pollResults = document.getElementById('poll-results');
  var pollNote = document.getElementById('poll-note');

  function readVotes() {
    try {
      var v = JSON.parse(localStorage.getItem('bfc-poll') || 'null');
      if (Array.isArray(v) && v.length === 3) return v;
    } catch (e) {}
    return [0, 0, 0];
  }
  function showResults(mine) {
    var votes = readVotes();
    var total = votes.reduce(function (a, b) { return a + b; }, 0) || 1;
    pollBox.hidden = true;
    pollResults.hidden = false;
    pollResults.innerHTML = pollLabels.map(function (label, i) {
      var pct = Math.round((votes[i] / total) * 100);
      return '<div class="poll-result' + (i === mine ? ' mine' : '') + '">' +
        '<span>' + label + (i === mine ? ' ✓' : '') + ' — <b>' + pct + '%</b></span>' +
        '<div class="bar"><div class="fill" style="width:' + pct + '%"></div></div></div>';
    }).join('');
    pollNote.textContent = 'Dhanyabad! Your vote is saved on this device. ' +
      'Real member polls run on the fan club site.';
  }
  var myVote = null;
  try { myVote = localStorage.getItem('bfc-poll-mine'); } catch (e) {}
  if (pollBox && myVote !== null && myVote !== '') showResults(parseInt(myVote, 10));

  if (pollBox) pollBox.addEventListener('click', function (e) {
    var btn = e.target.closest('.poll-option');
    if (!btn) return;
    var choice = parseInt(btn.getAttribute('data-choice'), 10);
    var votes = readVotes();
    votes[choice] += 1;
    try {
      localStorage.setItem('bfc-poll', JSON.stringify(votes));
      localStorage.setItem('bfc-poll-mine', String(choice));
    } catch (err) {}
    showResults(choice);
  });

  /* ---- join form + supporter card preview (device only) ---- */
  var form = document.getElementById('join-form');
  var msg = document.getElementById('join-msg');
  if (form) {
  var nameInput = form.elements.name;
  var cityInput = form.elements.city;
  var emailInput = form.elements.email;
  var typeInput = form.elements.mtype;
  var photoInput = form.elements.photo;
  window.__bfcPhoto = null;

  function memberId() {
    var s = ((nameInput.value || '') + '|' + (emailInput.value || '')).toLowerCase(), h = 0;
    for (var i = 0; i < s.length; i++) h = ((h << 5) - h + s.charCodeAt(i)) >>> 0;
    return 'BAAS-' + new Date().getFullYear() + '-' + String(1 + (h % 999)).padStart(3, '0');
  }
  function paintCard() {
    document.getElementById('card-name').textContent = nameInput.value.trim() || 'Your Name';
    document.getElementById('card-city').textContent = cityInput.value.trim() || 'Birgunj, Nepal';
    document.getElementById('card-number').textContent = memberId();
    document.getElementById('card-type').textContent = typeInput.value;
    document.getElementById('card-badge').innerHTML =
      typeInput.value.replace(' Member', '<br>MEMBER').toUpperCase();
    document.getElementById('card-valid').textContent =
      '31 Dec ' + (new Date().getFullYear() + 1);
  }
  nameInput.addEventListener('input', paintCard);
  cityInput.addEventListener('input', paintCard);
  emailInput.addEventListener('input', paintCard);
  typeInput.addEventListener('change', paintCard);
  photoInput.addEventListener('change', function () {
    var f = photoInput.files && photoInput.files[0];
    if (!f) return;
    if (f.size > 5 * 1024 * 1024) { msg.textContent = 'Photo 5MB bhanda sano halnus hai.'; return; }
    var reader = new FileReader();
    reader.onload = function () {
      window.__bfcPhoto = reader.result;
      var img = document.getElementById('card-photo');
      img.src = reader.result; img.hidden = false;
      document.getElementById('card-photo-empty').hidden = true;
    };
    reader.readAsDataURL(f);
  });
  paintCard();

  try {
    var saved = JSON.parse(localStorage.getItem('bfc-join') || 'null');
    if (saved) {
      nameInput.value = saved.name || '';
      cityInput.value = saved.city || '';
      emailInput.value = saved.email || '';
      if (saved.mtype) typeInput.value = saved.mtype;
      form.elements.reason.value = saved.reason || '';
      paintCard();
    }
  } catch (e) {}

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var name = nameInput.value.trim();
    var email = emailInput.value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      msg.style.color = '#9e3429';
      msg.textContent = 'Sahi email halnus — card yahi mail ma aauchha.';
      emailInput.focus();
      return;
    }
    if (!name) {
      msg.style.color = '#9e3429';
      msg.textContent = 'Please write your name first.';
      nameInput.focus();
      return;
    }
    paintCard();
    try {
      localStorage.setItem('bfc-join', JSON.stringify({
        name: name, email: email, mtype: typeInput.value,
        city: cityInput.value.trim(),
        reason: form.elements.reason.value.trim()
      }));
    } catch (err) {}
    msg.style.color = '';
    msg.textContent = 'Swagat chha, ' + name.split(' ')[0] +
      '! Application ready chha. Real site ma admin approve garepachi card ' + email + ' ma pathainchha.';
    document.getElementById('member-card').scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
  }
})();

/* ---- premium card: tilt shine + PNG download (black / orange / gold) ---- */
(function () {
  'use strict';
  var card = document.getElementById('member-card');
  if (!card) return;
  card.addEventListener('pointermove', function (e) {
    var r = card.getBoundingClientRect();
    var x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
    card.style.transform = 'rotateY(' + ((x - .5) * 10) + 'deg) rotateX(' + ((.5 - y) * 7) + 'deg)';
    card.style.setProperty('--mx', (x * 100) + '%');
    card.style.setProperty('--my', (y * 100) + '%');
  });
  card.addEventListener('pointerleave', function () { card.style.transform = ''; });

  var dl=document.getElementById('download-card'); if(dl) dl.addEventListener('click', function () {
    var name = document.getElementById('card-name').textContent;
    var city = document.getElementById('card-city').textContent;
    var mid = document.getElementById('card-number').textContent;
    var type = document.getElementById('card-type').textContent;
    var valid = document.getElementById('card-valid').textContent;
    var W = 1600, H = 1000;
    var c = document.createElement('canvas'); c.width = W; c.height = H;
    var g = c.getContext('2d');

    function finish() {
      var a = document.createElement('a');
      a.download = 'birgunj-all-stars-fan-card.png';
      a.href = c.toDataURL('image/png');
      a.click();
    }
    function draw(photoImg, qrImg) {
      var grad = g.createLinearGradient(0, 0, W, H);
      grad.addColorStop(0, '#241407'); grad.addColorStop(.52, '#0d0a07'); grad.addColorStop(1, '#000');
      g.fillStyle = grad; g.beginPath(); g.roundRect(0, 0, W, H, 48); g.fill();
      var glow = g.createRadialGradient(1450, 260, 40, 1450, 260, 620);
      glow.addColorStop(0, 'rgba(255,90,0,.4)'); glow.addColorStop(1, 'rgba(255,90,0,0)');
      g.fillStyle = glow; g.fillRect(0, 0, W, H);
      g.strokeStyle = '#d9a441'; g.lineWidth = 5;
      g.beginPath(); g.roundRect(16, 16, W - 32, H - 32, 40); g.stroke();
      g.lineWidth = 2; g.beginPath(); g.roundRect(30, 30, W - 60, H - 60, 34); g.stroke();
      // orange diagonal stripes top-left
      g.save(); g.beginPath(); g.roundRect(0, 0, W, H, 48); g.clip();
      g.fillStyle = 'rgba(255,90,0,.75)';
      for (var i = 0; i < 5; i++) {
        g.save(); g.translate(-60 + i * 52, -40); g.rotate(.5); g.fillRect(0, 0, 18, 340); g.restore();
      }
      g.restore();
      // crest: orange disc, black ring, gold gate
      g.fillStyle = '#ff5a00'; g.beginPath(); g.arc(185, 190, 128, 0, 7); g.fill();
      g.fillStyle = '#0a0a0a'; g.beginPath(); g.arc(185, 190, 96, 0, 7); g.fill();
      g.strokeStyle = '#d9a441'; g.lineWidth = 4; g.beginPath(); g.arc(185, 190, 96, 0, 7); g.stroke();
      g.lineWidth = 2.5; g.beginPath(); g.arc(185, 198, 64, 0, 7); g.stroke();
      g.fillStyle = '#fff'; g.textAlign = 'center'; g.font = 'bold 30px Arial';
      g.fillText('BIRGUNJ', 185, 138);
      g.font = 'bold 27px Arial'; g.fillText('ALL STARS', 185, 268);
      g.fillStyle = '#e8c877';
      g.beginPath(); g.moveTo(185, 160); g.lineTo(216, 184); g.lineTo(154, 184); g.closePath(); g.fill();
      g.fillRect(166, 184, 38, 20);
      g.beginPath(); g.moveTo(146, 204); g.lineTo(224, 204); g.lineTo(236, 224); g.lineTo(134, 224); g.closePath(); g.fill();
      g.fillRect(138, 224, 20, 38); g.fillRect(212, 224, 20, 38);
      g.fillStyle = '#0a0a0a';
      g.beginPath(); g.moveTo(162, 262); g.lineTo(162, 238); g.quadraticCurveTo(185, 218, 208, 238);
      g.lineTo(208, 262); g.closePath(); g.fill();
      // titles
      g.fillStyle = '#e8cf9a'; g.font = 'bold 25px Arial';
      g.fillText('F O O T B A L L   •   P A S S I O N   •   O U R   C I T Y', 800, 92);
      var wg = g.createLinearGradient(0, 110, 0, 200);
      wg.addColorStop(0, '#fff'); wg.addColorStop(1, '#ffd9bd');
      g.fillStyle = wg; g.font = '900 104px Arial'; g.fillText('BIRGUNJ', 800, 205);
      var og = g.createLinearGradient(0, 215, 0, 320);
      og.addColorStop(0, '#ffe9ad'); og.addColorStop(.55, '#f5a623'); og.addColorStop(1, '#c46a00');
      g.fillStyle = og; g.font = '900 112px Arial'; g.fillText('ALL STARS', 800, 322);
      g.fillStyle = '#fff'; g.font = '900 40px Arial';
      g.fillText('F A N   C L U B', 800, 378);
      g.fillStyle = '#f4e7c8'; g.font = 'italic 42px Georgia';
      g.fillText('Together We Support, Forever We Roar!', 800, 432);
      // premium badge
      var bg2 = g.createLinearGradient(1330, 40, 1330, 330);
      bg2.addColorStop(0, '#ffb25e'); bg2.addColorStop(.58, '#ff5a00'); bg2.addColorStop(1, '#c23e00');
      g.fillStyle = bg2;
      g.beginPath(); g.moveTo(1335, 36); g.lineTo(1545, 36); g.lineTo(1545, 250);
      g.lineTo(1440, 330); g.lineTo(1335, 250); g.closePath(); g.fill();
      g.fillStyle = '#fff'; g.font = '54px Arial'; g.fillText('♛', 1440, 118);
      g.font = '900 40px Arial';
      var parts = type.replace(' Member', '').toUpperCase();
      g.fillText(parts, 1440, 178); g.fillText('MEMBER', 1440, 226);
      g.font = '30px Arial'; g.fillText('★ ★ ★', 1440, 272);
      // photo
      g.save(); g.beginPath(); g.roundRect(70, 470, 300, 340, 26); g.clip();
      if (photoImg) {
        var s = Math.max(300 / photoImg.width, 340 / photoImg.height);
        g.drawImage(photoImg, 70 + (300 - photoImg.width * s) / 2,
          470 + (340 - photoImg.height * s) / 2, photoImg.width * s, photoImg.height * s);
      } else {
        g.fillStyle = '#2b1503'; g.fillRect(70, 470, 300, 340);
        g.font = '110px Arial'; g.fillText('⚽', 220, 680);
      }
      g.restore();
      g.strokeStyle = '#ff5a00'; g.lineWidth = 6;
      g.beginPath(); g.roundRect(70, 470, 300, 340, 26); g.stroke();
      // details
      var rows = [['MEMBER NAME', name], ['MEMBER ID', mid],
                  ['MEMBERSHIP TYPE', type], ['VALID TILL', valid]];
      g.textAlign = 'left';
      rows.forEach(function (r, i) {
        var y = 545 + i * 82;
        g.fillStyle = '#ffe3cc'; g.font = 'bold 27px Arial'; g.fillText(r[0], 430, y);
        g.fillStyle = '#e8cf9a'; g.fillText(':', 735, y);
        g.fillStyle = i === 2 ? '#f5a623' : '#fff';
        g.font = (i === 2 ? '900 ' : '650 ') + '36px Arial';
        g.fillText(String(r[1]).slice(0, 30), 775, y);
      });
      // flag
      g.save(); g.translate(1335, 560); g.rotate(-.09);
      g.fillStyle = '#140b03'; g.strokeStyle = 'rgba(255,90,0,.7)'; g.lineWidth = 3;
      g.beginPath(); g.roundRect(-105, -95, 210, 190, 8); g.fill(); g.stroke();
      g.fillStyle = '#fff'; g.textAlign = 'center'; g.font = '900 34px Arial';
      g.fillText('★', 0, -38); g.fillText('BIRGUNJ', 0, 12); g.fillText('ALL STARS', 0, 58);
      g.restore();
      // footer
      g.strokeStyle = 'rgba(217,164,65,.45)'; g.lineWidth = 2;
      g.beginPath(); g.moveTo(70, 852); g.lineTo(1530, 852); g.stroke();
      g.textAlign = 'left'; g.fillStyle = '#f5a623'; g.font = '34px Arial';
      g.fillText('📍', 70, 932);
      g.fillStyle = '#fff'; g.font = '650 34px Arial';
      g.fillText(city.slice(0, 26), 122, 932);
      var bn = g.createLinearGradient(560, 0, 1060, 0);
      bn.addColorStop(0, '#c23e00'); bn.addColorStop(.5, '#ff5a00'); bn.addColorStop(1, '#c23e00');
      g.fillStyle = bn;
      g.beginPath(); g.moveTo(585, 878); g.lineTo(1060, 878); g.lineTo(1032, 940); g.lineTo(557, 940);
      g.closePath(); g.fill();
      g.fillStyle = '#fff'; g.textAlign = 'center'; g.font = '900 32px Arial';
      g.fillText('ONE CLUB • ONE FAMILY', 808, 922);
      g.font = 'italic 46px Georgia'; g.fillText('Brishab', 1215, 918);
      g.fillStyle = '#e8cf9a'; g.font = '24px Arial'; g.fillText('Club President', 1215, 952);
      if (qrImg) {
        g.fillStyle = '#fff'; g.beginPath(); g.roundRect(1380, 862, 112, 112, 12); g.fill();
        g.drawImage(qrImg, 1388, 870, 96, 96);
      }
      finish();
    }
    var qr = new Image();
    qr.onload = function () {
      if (window.__bfcPhoto) {
        var ph = new Image();
        ph.onload = function () { draw(ph, qr); };
        ph.onerror = function () { draw(null, qr); };
        ph.src = window.__bfcPhoto;
      } else draw(null, qr);
    };
    qr.onerror = function () { draw(null, null); };
    qr.src = 'assets/join-qr.svg';
  });
})();

/* Player spotlight auto-slider */
document.addEventListener('DOMContentLoaded', function () {
  var track = document.querySelector('.spot-track');
  if (!track) return;
  var slides = track.children.length, i = 0, timer = null;
  var count = document.querySelector('.spot-count');
  function show(n) {
    i = (n + slides) % slides;
    track.style.transform = 'translateX(-' + (i * 100) + '%)';
    if (count) count.textContent = String(i + 1).padStart(2, '0') + ' / ' + String(slides).padStart(2, '0');
  }
  function auto() { clearInterval(timer); if (slides > 1) timer = setInterval(function () { show(i + 1); }, 4000); }
  var prev = document.querySelector('.spot-prev'), next = document.querySelector('.spot-next');
  if (prev) prev.addEventListener('click', function () { show(i - 1); auto(); });
  if (next) next.addEventListener('click', function () { show(i + 1); auto(); });
  show(0); auto();
});
