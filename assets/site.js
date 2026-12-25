// Birgunj All Stars Fan Club — public page behaviour.
// Everything here runs in the visitor's browser only. Real member accounts,
// polls and predictions live in the PHP/MySQL app (index.php).
(function () {
  'use strict';

  var year = new Date().getFullYear();
  document.getElementById('year').textContent = year;
  document.getElementById('card-year').textContent = year;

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
  if (myVote !== null && myVote !== '') showResults(parseInt(myVote, 10));

  pollBox.addEventListener('click', function (e) {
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
  var nameInput = form.elements.name;
  var cityInput = form.elements.city;

  function paintCard() {
    document.getElementById('card-name').textContent = nameInput.value.trim() || 'Your Name';
    document.getElementById('card-city').textContent = cityInput.value.trim() || 'Birgunj, Nepal';
  }
  nameInput.addEventListener('input', paintCard);
  cityInput.addEventListener('input', paintCard);

  try {
    var saved = JSON.parse(localStorage.getItem('bfc-join') || 'null');
    if (saved) {
      nameInput.value = saved.name || '';
      cityInput.value = saved.city || '';
      form.elements.reason.value = saved.reason || '';
      paintCard();
    }
  } catch (e) {}

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var name = nameInput.value.trim();
    if (!name) {
      msg.style.color = '#9e3429';
      msg.textContent = 'Please write your name first.';
      nameInput.focus();
      return;
    }
    paintCard();
    try {
      localStorage.setItem('bfc-join', JSON.stringify({
        name: name,
        city: cityInput.value.trim(),
        reason: form.elements.reason.value.trim()
      }));
    } catch (err) {}
    msg.style.color = '';
    msg.textContent = 'Swagat chha, ' + name.split(' ')[0] +
      '! Your card preview is ready — details saved only on this device.';
    document.getElementById('member-card').scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
})();
