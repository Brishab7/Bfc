<?php
require __DIR__.'/app/bootstrap.php';
verify_csrf();
$path=trim(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),'/');
$base=trim(dirname($_SERVER['SCRIPT_NAME']),'/'); if($base && str_starts_with($path,$base)) $path=trim(substr($path,strlen($base)),'/');
$path=$path ?: 'home';
if ($path==='logout') {
 $_SESSION=[]; $params=session_get_cookie_params();
 setcookie(session_name(),'',time()-42000,$params['path'],$params['domain'],$params['secure'],$params['httponly']);
 session_destroy(); redirect('home');
}
if ($path==='register' && is_post()) {
 $name=trim($_POST['name']??''); $email=strtolower(trim($_POST['email']??'')); $phone=trim($_POST['phone']??''); $pass=$_POST['password']??'';
 if (!$name || mb_strlen($name)>120 || !filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($phone)>30 || strlen($pass)<10 || strlen($pass)>200) flash('error','Enter a valid name/email and a password of at least 10 characters.');
 else {
  try { $q=$pdo->prepare('INSERT INTO users(name,email,phone,password_hash) VALUES(?,?,?,?)'); $q->execute([$name,$email,$phone,password_hash($pass,PASSWORD_DEFAULT)]); flash('success','Account created. You can now sign in.'); redirect('login'); }
  catch(PDOException $e) { flash('error','That email address is already registered.'); }
 }
}
if ($path==='login' && is_post()) {
 $email=strtolower(trim($_POST['email']??'')); $pass=$_POST['password']??'';
 $lockedUntil=(int)($_SESSION['login_locked_until']??0);
 if ($lockedUntil>time()) { flash('error','Too many failed attempts. Please wait a few minutes and try again.'); redirect('login'); }
 $q=$pdo->prepare("SELECT * FROM users WHERE email=? AND status='active'"); $q->execute([$email]); $u=$q->fetch();
 if($u && password_verify($pass,$u['password_hash'])) { unset($_SESSION['login_attempts'],$_SESSION['login_locked_until']); session_regenerate_id(true); $_SESSION['_csrf']=bin2hex(random_bytes(32)); unset($u['password_hash']); $_SESSION['user']=$u; redirect($u['role']==='member'?'dashboard':'admin'); }
 $_SESSION['login_attempts']=(int)($_SESSION['login_attempts']??0)+1;
 if ($_SESSION['login_attempts']>=5) { $_SESSION['login_locked_until']=time()+300; $_SESSION['login_attempts']=0; }
 flash('error','Invalid email or password.');
}
if ($path==='membership' && is_post()) {
 require_login();
 $city=mb_substr(trim($_POST['city']??''),0,100); $reason=mb_substr(trim($_POST['reason']??''),0,2000);
 $q=$pdo->prepare("SELECT COUNT(*) FROM membership_applications WHERE user_id=? AND status='pending'"); $q->execute([user()['id']]);
 if ((int)$q->fetchColumn()>0) { flash('error','You already have a pending membership application.'); redirect('dashboard'); }
 $q=$pdo->prepare("INSERT INTO membership_applications(user_id,city,reason) VALUES(?,?,?)");
 $q->execute([user()['id'],$city,$reason]); flash('success','Membership application submitted for review.'); redirect('dashboard');
}
if ($path==='poll-vote' && is_post()) {
 require_login();
 $q=$pdo->prepare("SELECT COUNT(*) FROM polls WHERE id=? AND status='open'"); $q->execute([(int)($_POST['poll_id']??0)]);
 if ((int)$q->fetchColumn()===0) { flash('error','This poll is closed.'); redirect('community'); }
 $q=$pdo->prepare("INSERT INTO poll_votes(poll_id,user_id,choice) VALUES(?,?,?)");
 try {$q->execute([(int)($_POST['poll_id']??0),user()['id'],($_POST['choice']??'A')==='B'?'B':'A']); flash('success','Your vote has been recorded.');}
 catch(Throwable $e){flash('error','You may have already voted, or this poll is closed.');} redirect('community');
}
if ($path==='prediction' && is_post()) {
 require_login(); $mid=(int)($_POST['match_id']??0); $h=max(0,min(20,(int)($_POST['home_score']??0))); $a=max(0,min(20,(int)($_POST['away_score']??0)));
 $q=$pdo->prepare("SELECT kickoff_at,status FROM matches WHERE id=?"); $q->execute([$mid]); $m=$q->fetch();
 if($m && $m['status']==='upcoming' && (!$m['kickoff_at'] || strtotime($m['kickoff_at'])>time())) {
  $q=$pdo->prepare("INSERT INTO predictions(match_id,user_id,home_score,away_score) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE home_score=VALUES(home_score),away_score=VALUES(away_score)");
  $q->execute([$mid,user()['id'],$h,$a]); flash('success','Prediction saved.');
 } else flash('error','Predictions are closed for this match.');
 redirect('matches');
}
if ($path==='admin-save' && is_post()) {
 require_admin();
 $kind=$_POST['kind']??'news'; $title=mb_substr(trim($_POST['title']??''),0,220); $body=trim($_POST['body']??'');
 $dt=function($v){ $v=trim((string)($v??'')); if($v==='') return null; $ts=strtotime($v); return $ts?date('Y-m-d H:i:s',$ts):null; };
 if($title==='') { flash('error','Title is required.'); redirect('admin'); }
 if($kind==='match') {
  $status=in_array($_POST['status']??'', ['upcoming','live','completed'], true)?$_POST['status']:'upcoming';
  $q=$pdo->prepare("INSERT INTO matches(opponent,competition,venue,kickoff_at,status) VALUES(?,?,?,?,?)");
  $q->execute([mb_substr($title,0,150),mb_substr(trim($_POST['competition']??''),0,150),mb_substr(trim($_POST['venue']??''),0,180),$dt($_POST['kickoff_at']??null),$status]);
 } elseif($kind==='poll') {
  $oa=mb_substr(trim($_POST['option_a']??''),0,150); $ob=mb_substr(trim($_POST['option_b']??''),0,150);
  if($oa===''||$ob==='') { flash('error','Both poll options are required.'); redirect('admin'); }
  $q=$pdo->prepare("INSERT INTO polls(question,option_a,option_b) VALUES(?,?,?)"); $q->execute([mb_substr($title,0,240),$oa,$ob]);
 } else {
  if($body==='') { flash('error','Body text is required for news and events.'); redirect('admin'); }
  $type=$kind==='event'?'event':'news'; $slug=slugify($title).'-'.bin2hex(random_bytes(2));
  $q=$pdo->prepare("INSERT INTO posts(title,slug,body,type,status,event_date,created_by) VALUES(?,?,?,?,?,?,?)");
  $q->execute([$title,$slug,$body,$type,'published',$type==='event'?$dt($_POST['event_date']??null):null,user()['id']]);
 }
 flash('success','Content saved.'); redirect('admin');
}
if ($path==='admin-membership' && is_post()) {
 require_admin(); $q=$pdo->prepare("UPDATE membership_applications SET status=?,reviewed_by=? WHERE id=?");
 $q->execute([($_POST['decision']??'')==='approved'?'approved':'rejected',user()['id'],(int)($_POST['application_id']??0)]); redirect('admin');
}
if ($path==='dashboard') require_login();
if ($path==='admin') require_admin();
$known=['home','about','news','events','matches','community','register','login','dashboard','admin'];
$articleItem=null;
if (str_starts_with($path,'article/')) {
 $q=$pdo->prepare("SELECT * FROM posts WHERE slug=? AND status='published'"); $q->execute([substr($path,8)]); $articleItem=$q->fetch() ?: null;
 if (!$articleItem) http_response_code(404);
} elseif (!in_array($path,$known,true)) {
 http_response_code(404);
}
function rows(PDO $pdo,string $sql):array { return $pdo->query($sql)->fetchAll(); }
$news=rows($pdo,"SELECT * FROM posts WHERE type='news' AND status='published' ORDER BY created_at DESC LIMIT 4");
$events=rows($pdo,"SELECT * FROM posts WHERE type='event' AND status='published' AND (event_date IS NULL OR event_date>=NOW()) ORDER BY event_date ASC,created_at DESC LIMIT 3");
$matches=rows($pdo,"SELECT * FROM matches ORDER BY COALESCE(kickoff_at,'9999-12-31') ASC LIMIT 5");
$polls=rows($pdo,"SELECT * FROM polls WHERE status='open' ORDER BY id DESC LIMIT 3");
$allMatches=rows($pdo,"SELECT * FROM matches ORDER BY COALESCE(kickoff_at,'9999-12-31') ASC LIMIT 50");
?><!doctype html><html lang="<?=e(lang())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="description" content="Birgunj fan community — sport, city pride and Madhesh culture."><meta property="og:title" content="Birgunj All Stars Fan Club"><meta property="og:description" content="One city. One passion. One family."><meta property="og:type" content="website"><link rel="icon" href="<?=e(url('assets/favicon.svg'))?>" type="image/svg+xml"><title><?=e(setting($pdo,'site_name','Birgunj All Stars Fan Club'))?></title><link rel="stylesheet" href="<?=e(url('assets/style.css?v=4'))?>"></head><body>
<header class="topbar"><a class="brand" href="<?=e(url('home'))?>"><span class="brand-mark">BA</span><span>BIRGUNJ <b>ALL STARS</b><small>FAN COMMUNITY</small></span></a><nav><a href="<?=e(url('home'))?>"><?=t('home')?></a><a href="<?=e(url('news'))?>"><?=t('news')?></a><a href="<?=e(url('matches'))?>"><?=t('matches')?></a><a href="<?=e(url('events'))?>"><?=t('events')?></a><a href="<?=e(url('community'))?>"><?=t('community')?></a><?php if(user()): ?><a href="<?=e(url(user()['role']==='member'?'dashboard':'admin'))?>"><?=t('dashboard')?></a><?php else: ?><a href="<?=e(url('login'))?>"><?=t('login')?></a><?php endif; ?></nav><div class="nav-actions"><select aria-label="Language" onchange="location.href=location.pathname+'?lang='+this.value"><option value="en" <?=lang()==='en'?'selected':''?>>EN</option><option value="ne" <?=lang()==='ne'?'selected':''?>>ने</option><option value="bho" <?=lang()==='bho'?'selected':''?>>भोज</option><option value="mai" <?=lang()==='mai'?'selected':''?>>मै</option></select><a class="btn small primary" href="<?=e(url(user()?'logout':'register'))?>"><?=user()?t('logout'):t('join')?></a></div></header>
<?php if($msg=flash('success')): ?><div class="flash success"><?=e($msg)?></div><?php endif; ?><?php if($msg=flash('error')): ?><div class="flash"><?=e($msg)?></div><?php endif; ?>
<main>
<?php if($path==='home'): ?>
<section class="hero"><div class="hero-copy"><span class="eyebrow">BIRGUNJ • MADHESH • NEPAL</span><h1><?=t('hero_title')?></h1><p><?=t('hero_sub')?></p><div class="hero-buttons"><a class="btn primary" href="<?=e(url('register'))?>"><?=t('join')?> <span>↗</span></a><a class="btn ghost" href="<?=e(url('about'))?>"><?=t('about')?></a></div><div class="hero-note">Independent supporter community · Built with local pride</div></div><div class="hero-art"><div class="sun"></div><div class="art-word">BIRGUNJ</div><div class="art-sub">OUR CITY. OUR PRIDE.</div><div class="art-lines"></div></div></section>
<section class="trust-strip"><span>LOCAL PRIDE</span><i></i><span>SPORTS COMMUNITY</span><i></i><span>MADHESH CULTURE</span><i></i><span>ONE FAMILY</span></section>
<section class="section"><div class="section-head"><div><span class="eyebrow">THE LATEST</span><h2><?=t('latest_news')?></h2></div><a class="text-link" href="<?=e(url('news'))?>">View all ↗</a></div><div class="cards"><?php foreach($news as $n): ?><article class="content-card"><span class="tag">NEWS</span><h3><?=e($n['title'])?></h3><p><?=e(excerpt(strip_tags($n['body'])))?></p><a href="<?=e(url('article/'.$n['slug']))?>"><?=t('read_more')?> ↗</a></article><?php endforeach; if(!$news): ?><p class="muted"><?=t('no_items')?></p><?php endif; ?></div></section>
<section class="section dark-section"><div class="section-head"><div><span class="eyebrow">ON THE FIELD</span><h2><?=t('upcoming_matches')?></h2></div><a class="text-link" href="<?=e(url('matches'))?>">Match centre ↗</a></div><div class="match-list"><?php foreach($matches as $m): ?><div class="match-row"><div><span class="tag"><?=e(strtoupper($m['status']))?></span><h3>Birgunj All Stars <em>vs</em> <?=e($m['opponent'])?></h3><p><?=e($m['competition']?:'Fixture')?> · <?=e($m['venue']?:'Venue TBA')?></p></div><strong><?= $m['kickoff_at']?e(date('d M Y, H:i',strtotime($m['kickoff_at']))):'Date TBA' ?></strong></div><?php endforeach; if(!$matches): ?><p class="muted">Fixtures will appear here when verified information is added.</p><?php endif; ?></div></section>
<section class="section"><div class="section-head"><div><span class="eyebrow">MEET OFFLINE</span><h2><?=t('upcoming_events')?></h2></div></div><div class="cards"><?php foreach($events as $ev): ?><article class="content-card"><span class="tag">COMMUNITY EVENT</span><h3><?=e($ev['title'])?></h3><p><?=e(excerpt(strip_tags($ev['body'])))?></p><small><?=e($ev['event_date']?date('d M Y, H:i',strtotime($ev['event_date'])):'Date to be announced')?></small></article><?php endforeach; if(!$events): ?><p class="muted"><?=t('no_items')?></p><?php endif; ?></div></section>
<?php elseif($path==='about'): ?><section class="page-hero"><span class="eyebrow">WHO WE ARE</span><h1>A fan community rooted in Birgunj.</h1><p>A place for supporters to connect through sport, friendship and Madhesh's rich cultural identity.</p></section><section class="section prose"><h2>Our purpose</h2><p>Bring supporters together, celebrate the city, encourage positive participation and create a welcoming community for fans at home and abroad.</p><div class="notice">This website is an independent supporter-community platform. Do not present it as an official club channel unless written authorization has been obtained.</div><h2>Our values</h2><p>Respect · Inclusion · Local culture · Fair play · Community service</p></section>
<?php elseif($path==='news' || $path==='events'): $type=$path==='events'?'event':'news'; $items=$pdo->prepare("SELECT * FROM posts WHERE type=? AND status='published' ORDER BY created_at DESC");$items->execute([$type]); ?><section class="page-hero"><span class="eyebrow">COMMUNITY JOURNAL</span><h1><?=e(ucfirst($type))?></h1><p>Stories and updates from the supporter community.</p></section><section class="section"><div class="cards"><?php foreach($items as $item): ?><article class="content-card"><span class="tag"><?=e(strtoupper($type))?></span><h3><?=e($item['title'])?></h3><p><?=e(excerpt(strip_tags($item['body']),220))?></p><small><?=e(date('d M Y',strtotime($item['created_at'])))?></small></article><?php endforeach; ?></div></section>
<?php elseif(str_starts_with($path,'article/')): $item=$articleItem; ?><section class="section prose"><?php if($item): ?><span class="eyebrow"><?=e(strtoupper($item['type']))?></span><h1><?=e($item['title'])?></h1><p class="muted"><?=e(date('d M Y',strtotime($item['created_at'])))?></p><div><?=nl2br(e($item['body']))?></div><?php else: ?><h1>Article not found</h1><?php endif; ?></section>
<?php elseif($path==='matches'): ?><section class="page-hero"><span class="eyebrow">MATCH CENTRE</span><h1>Fixtures & predictions</h1><p>Only publish match details after verification by an authorized content manager.</p></section><section class="section"><div class="match-list"><?php foreach($allMatches as $m): ?><div class="match-row"><div><span class="tag"><?=e(strtoupper($m['status']))?></span><h3>Birgunj All Stars <em>vs</em> <?=e($m['opponent'])?></h3><p><?=e($m['competition']?:'')?></p><small><?=e($m['venue']?:'Venue TBA')?> · <?=e($m['kickoff_at']?:'Date TBA')?></small></div><?php if($m['status']==='completed'): ?><strong><?=e((string)$m['home_score'])?> - <?=e((string)$m['away_score'])?></strong><?php elseif(user()): ?><form method="post" action="<?=e(url('prediction'))?>"><?=csrf_field()?><input type="hidden" name="match_id" value="<?=$m['id']?>"><div class="score-input"><input type="number" min="0" max="20" name="home_score" placeholder="Home" required><b>:</b><input type="number" min="0" max="20" name="away_score" placeholder="Away" required></div><button class="btn small primary">Predict</button></form><?php else: ?><a href="<?=e(url('login'))?>">Login to predict</a><?php endif; ?></div><?php endforeach; if(!$allMatches): ?><p class="muted">No verified fixtures published.</p><?php endif; ?></div></section>
<?php elseif($path==='community'): ?><section class="page-hero"><span class="eyebrow">FAN ZONE</span><h1>Have your say.</h1><p>Participate in community polls. One account, one vote per poll.</p></section><section class="section"><div class="cards"><?php foreach($polls as $poll): ?><article class="content-card"><span class="tag">COMMUNITY POLL</span><h3><?=e($poll['question'])?></h3><?php if(user()): ?><form method="post" action="<?=e(url('poll-vote'))?>"><?=csrf_field()?><input type="hidden" name="poll_id" value="<?=$poll['id']?>"><label class="choice"><input type="radio" name="choice" value="A" checked> <?=e($poll['option_a'])?></label><label class="choice"><input type="radio" name="choice" value="B"> <?=e($poll['option_b'])?></label><button class="btn primary small">Vote</button></form><?php else: ?><p><a href="<?=e(url('login'))?>">Login</a> to vote.</p><?php endif; ?></article><?php endforeach; if(!$polls): ?><p class="muted">No active polls.</p><?php endif; ?></div></section>
<?php elseif($path==='register'): ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">JOIN THE COMMUNITY</span><h1>Create your account</h1><label><?=t('name')?><input name="name" required maxlength="120"></label><label><?=t('email')?><input type="email" name="email" required></label><label><?=t('phone')?><input name="phone"></label><label><?=t('password')?><input type="password" name="password" minlength="10" required></label><button class="btn primary">Create account</button><p>Already registered? <a href="<?=e(url('login'))?>">Sign in</a></p></form></section>
<?php elseif($path==='login'): ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">MEMBER ACCESS</span><h1>Welcome back.</h1><label><?=t('email')?><input type="email" name="email" required></label><label><?=t('password')?><input type="password" name="password" required></label><button class="btn primary">Sign in</button><p>New here? <a href="<?=e(url('register'))?>">Create an account</a></p></form></section>
<?php elseif($path==='dashboard'): require_login(); $q=$pdo->prepare('SELECT * FROM membership_applications WHERE user_id=? ORDER BY id DESC');$q->execute([user()['id']]);$apps=$q->fetchAll(); ?><section class="page-hero"><span class="eyebrow">MEMBER SPACE</span><h1><?=t('welcome')?>, <?=e(user()['name'])?></h1><p>Your supporter account and membership applications.</p></section><section class="section"><div class="dashboard-card"><div class="member-card"><span class="flood flood-l"></span><span class="flood flood-r"></span><span class="pitch-circle"></span><span class="pitch-line"></span><div class="member-top"><span class="brand-mark">BA</span><span>BIRGUNJ <b>ALL STARS</b><small>SUPPORTER CARD &middot; FAN CLUB</small></span><span class="card-season"><?=date('Y')?></span></div><div class="card-mid"><span class="card-chip"></span><span class="card-number">BAFC &middot; <?=e(str_pad((string)user()['id'],4,'0',STR_PAD_LEFT))?> <?=e(date('Y',strtotime(user()['created_at']??'now')))?></span><span class="card-ball">&#9917;</span></div><p class="member-name"><?=e(user()['name'])?></p><div class="member-meta"><span><small>ROLE</small><b><?=e(ucfirst(user()['role']))?></b></span><span><small>STAND</small><b>Home End</b></span><span><small>MEMBER SINCE</small><b><?=e(date('M Y',strtotime(user()['created_at']??'now')))?></b></span></div><div class="member-foot"><span>ONE CITY &middot; ONE PASSION &middot; ONE FAMILY</span><span class="barcode"></span></div></div></div><div class="dashboard-grid"><div class="panel"><h2>Account</h2><p><?=e(user()['email'])?></p><p>Role: <?=e(user()['role'])?></p><a class="btn ghost" href="<?=e(url('logout'))?>">Sign out</a></div><div class="panel"><h2><?=t('apply_membership')?></h2><form method="post" action="<?=e(url('membership'))?>"><?=csrf_field()?><label>City / country<input name="city" placeholder="Birgunj, Nepal"></label><label>Why would you like to join?<textarea name="reason" rows="4"></textarea></label><button class="btn primary">Submit application</button></form><h3>Application history</h3><?php foreach($apps as $a): ?><p>Application #<?=$a['id']?> — <b><?=e($a['status'])?></b></p><?php endforeach; ?></div></div></section>
<?php elseif($path==='admin'): require_admin(); $members=rows($pdo,'SELECT id,name,email,role,created_at FROM users ORDER BY id DESC LIMIT 20');$applications=rows($pdo,"SELECT a.*,u.name,u.email FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.status='pending' ORDER BY a.id DESC"); ?><section class="page-hero"><span class="eyebrow">CONTROL ROOM</span><h1>Administration</h1><p>Publish verified information and manage supporter membership.</p></section><section class="section"><div class="admin-grid"><div class="panel"><h2>Create content</h2><form method="post" action="<?=e(url('admin-save'))?>"><?=csrf_field()?><label>Content type<select name="kind" id="kind" onchange="toggleAdminFields()"><option value="news">News</option><option value="event">Event</option><option value="match">Match</option><option value="poll">Poll</option></select></label><label>Title / opponent / question<input name="title" required></label><div id="bodyField"><label>Body<textarea name="body" rows="5"></textarea></label></div><div id="eventField"><label>Event date/time<input type="datetime-local" name="event_date"></label></div><div id="matchFields" hidden><label>Competition<input name="competition"></label><label>Venue<input name="venue"></label><label>Kickoff<input type="datetime-local" name="kickoff_at"></label><label>Status<select name="status"><option value="upcoming">Upcoming</option><option value="live">Live</option><option value="completed">Completed</option></select></label></div><div id="pollFields" hidden><label>Option A<input name="option_a"></label><label>Option B<input name="option_b"></label></div><button class="btn primary">Publish / Save</button></form></div><div class="panel"><h2>Pending membership applications</h2><?php foreach($applications as $a): ?><div class="application"><b><?=e($a['name'])?></b><small><?=e($a['email'])?> · <?=e($a['city'])?></small><p><?=e($a['reason'])?></p><form method="post" action="<?=e(url('admin-membership'))?>"><?=csrf_field()?><input type="hidden" name="application_id" value="<?=$a['id']?>"><button class="btn small primary" name="decision" value="approved">Approve</button> <button class="btn small danger" name="decision" value="rejected">Reject</button></form></div><?php endforeach; if(!$applications): ?><p class="muted">No pending applications.</p><?php endif; ?></div></div><div class="panel"><h2>Recent accounts</h2><div class="table-scroll"><table><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr><?php foreach($members as $m): ?><tr><td><?=e($m['name'])?></td><td><?=e($m['email'])?></td><td><?=e($m['role'])?></td><td><?=e(date('d M Y',strtotime($m['created_at'])))?></td></tr><?php endforeach; ?></table></div></div></section>
<?php else: ?><section class="section"><h1>Page not found</h1><a href="<?=e(url('home'))?>">Return home</a></section><?php endif; ?>
</main><footer><div class="footer-inner"><div><a class="brand" href="<?=e(url('home'))?>"><span class="brand-mark">BA</span><span>BIRGUNJ <b>ALL STARS</b><small>FAN COMMUNITY</small></span></a><p>One city. One passion. One family.<br><a href="https://www.instagram.com/birgunjallstarsfc" target="_blank" rel="noopener" style="color:#e8cf9a;font-weight:700">@birgunjallstarsfc &#8599;</a></p></div><div class="footer-note"><?=e(setting($pdo,'authorization_notice','Independent supporter community.'))?><br>© <?=date('Y')?> Fan Community</div></div></footer><script src="<?=e(url('assets/app.js?v=4'))?>"></script></body></html>
