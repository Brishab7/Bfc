<?php
require __DIR__.'/app/bootstrap.php';
require __DIR__.'/app/mail.php';
require __DIR__.'/app/card.php';
require __DIR__.'/app/players.php';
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
  $q=$pdo->prepare('SELECT id FROM users WHERE email=?'); $q->execute([$email]);
  if ($q->fetch()) { flash('error','This email already has an account. Please sign in.'); redirect('login'); }
  if (smtp_configured()) {
   $_SESSION['_pending_register']=['name'=>$name,'email'=>$email,'phone'=>$phone,'password_hash'=>password_hash($pass,PASSWORD_DEFAULT)];
   if (otp_send($email,'register')) { flash('success','Verification code sent to '.$email.'. Enter it to finish creating your account.'); redirect('verify-otp'); }
   flash('error','Could not send verification email. Please try again or contact the fan club.');
  } else {
   try { $q=$pdo->prepare('INSERT INTO users(name,email,phone,password_hash) VALUES(?,?,?,?)'); $q->execute([$name,$email,$phone,password_hash($pass,PASSWORD_DEFAULT)]); flash('success','Account created. You can now sign in.'); redirect('login'); }
   catch(PDOException $e) { flash('error','That email address is already registered. Please sign in.'); redirect('login'); }
  }
 }
}
if ($path==='verify-otp' && is_post()) {
 $code=$_POST['otp']??'';
 if (!empty($_SESSION['_pending_register'])) {
  if (otp_verify($code,'register')) {
   $r=$_SESSION['_pending_register']; unset($_SESSION['_pending_register']);
   try { $q=$pdo->prepare('INSERT INTO users(name,email,phone,password_hash) VALUES(?,?,?,?)'); $q->execute([$r['name'],$r['email'],$r['phone'],$r['password_hash']]); flash('success','Email verified. Account created — now sign in.'); redirect('login'); }
   catch(PDOException $e) { flash('error','That email address is already registered. Please sign in.'); redirect('login'); }
  }
  flash('error','Wrong or expired code. Check your email and try again.');
 } elseif (!empty($_SESSION['_pending_admin'])) {
  if (otp_verify($code,'admin')) {
   $u=$_SESSION['_pending_admin']; unset($_SESSION['_pending_admin']);
   session_regenerate_id(true); $_SESSION['_csrf']=bin2hex(random_bytes(32)); $_SESSION['user']=$u;
   flash('success','Admin verified. Welcome back.'); redirect('admin');
  }
  flash('error','Wrong or expired code. Check your email and try again.');
 } else { flash('error','No verification in progress. Please sign in again.'); redirect('login'); }
}
if ($path==='resend-otp' && is_post()) {
 if (!empty($_SESSION['_pending_register'])) {
  $email=$_SESSION['_pending_register']['email'];
  flash(otp_send($email,'register')?'success':'error', 'New verification code sent to '.$email.'.');
  redirect('verify-otp');
 }
 if (!empty($_SESSION['_pending_admin'])) {
  $email=$_SESSION['_pending_admin']['email'];
  flash(otp_send($email,'admin')?'success':'error', 'New admin verification code sent to '.$email.'.');
  redirect('verify-otp');
 }
 redirect('login');
}
if ($path==='login' && is_post()) {
 $email=strtolower(trim($_POST['email']??'')); $pass=$_POST['password']??'';
 $lockedUntil=(int)($_SESSION['login_locked_until']??0);
 if ($lockedUntil>time()) { flash('error','Too many failed attempts. Please wait a few minutes and try again.'); redirect('login'); }
 $q=$pdo->prepare("SELECT * FROM users WHERE email=? AND status='active'"); $q->execute([$email]); $u=$q->fetch();
 if($u && password_verify($pass,$u['password_hash'])) { unset($_SESSION['login_attempts'],$_SESSION['login_locked_until']); unset($u['password_hash']);
  if ($u['role']!=='member' && smtp_configured()) {
   $_SESSION['_pending_admin']=$u;
   if (otp_send($u['email'],'admin')) { flash('success','Admin verification code sent to '.$u['email'].'. Enter it to open the admin panel.'); redirect('verify-otp'); }
   unset($_SESSION['_pending_admin']); flash('error','Could not send admin verification email. Check Gmail SMTP settings.');
  } else {
   session_regenerate_id(true); $_SESSION['_csrf']=bin2hex(random_bytes(32)); $_SESSION['user']=$u;
   if ($u['role']!=='member' && !smtp_configured()) flash('error','Security setup pending: add Gmail SMTP App Password in Admin > Settings. After that, admin login will ask OTP every time and new members will verify by email.');
   redirect($u['role']==='member'?'dashboard':'admin');
  }
 }
 $_SESSION['login_attempts']=(int)($_SESSION['login_attempts']??0)+1;
 if ($_SESSION['login_attempts']>=5) { $_SESSION['login_locked_until']=time()+300; $_SESSION['login_attempts']=0; }
 flash('error','Invalid email or password.');
}
if ($path==='membership' && is_post()) {
 require_login(); ensure_card_columns($pdo);
 $city=mb_substr(trim($_POST['city']??''),0,100); $reason=mb_substr(trim($_POST['reason']??''),0,2000);
 $contactEmail=strtolower(trim($_POST['contact_email']??'')) ?: (user()['email'] ?? '');
 $mtype=in_array($_POST['membership_type']??'', ['Premium Member','Regular Member'], true)?$_POST['membership_type']:'Premium Member';
 if (!filter_var($contactEmail,FILTER_VALIDATE_EMAIL)) { flash('error','Enter a valid email — your member card will be sent there after approval.'); redirect('dashboard'); }
 $q=$pdo->prepare("SELECT COUNT(*) FROM membership_applications WHERE user_id=? AND status='pending'"); $q->execute([user()['id']]);
 if ((int)$q->fetchColumn()>0) { flash('error','You already have a pending membership application.'); redirect('dashboard'); }
 $photoPath=null;
 if (!empty($_FILES['photo']['tmp_name']) && ($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK) {
  if (($_FILES['photo']['size']??0) > 5*1024*1024) { flash('error','Photo must be under 5MB.'); redirect('dashboard'); }
  $mime=mime_content_type($_FILES['photo']['tmp_name']);
  $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
  if (!$ext) { flash('error','Photo must be JPG, PNG or WebP.'); redirect('dashboard'); }
  $dir=BASE_PATH.'/uploads/members'; if (!is_dir($dir)) mkdir($dir,0755,true);
  $file='member-'.user()['id'].'-'.bin2hex(random_bytes(6)).'.'.$ext;
  if (move_uploaded_file($_FILES['photo']['tmp_name'],$dir.'/'.$file)) $photoPath='uploads/members/'.$file;
 }
 try {
  $q=$pdo->prepare("INSERT INTO membership_applications(user_id,city,reason,contact_email,membership_type,photo_path) VALUES(?,?,?,?,?,?)");
  $q->execute([user()['id'],$city,$reason,$contactEmail,$mtype,$photoPath]);
 } catch (Throwable $e) {
  $q=$pdo->prepare("INSERT INTO membership_applications(user_id,city,reason) VALUES(?,?,?)");
  $q->execute([user()['id'],$city,$reason]);
 }
 flash('success','Membership application submitted. After admin approval, your premium card photo will be emailed to '.$contactEmail.'.');
 redirect('dashboard');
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
 flash('success','Content saved.'); redirect('admin?page='.(['news'=>'news','event'=>'events','match'=>'matches','poll'=>'polls'][$kind]??'overview'));
}
if (($path==='admin-membership' || $path==='admin-resend-card') && is_post()) {
 require_admin(); ensure_card_columns($pdo);
 $appId=(int)($_POST['application_id']??0);
 $decision=$path==='admin-resend-card' ? 'approved' : (($_POST['decision']??'')==='approved'?'approved':'rejected');
 if ($decision==='rejected') {
  $q=$pdo->prepare("UPDATE membership_applications SET status='rejected',reviewed_by=? WHERE id=?");
  $q->execute([user()['id'],$appId]); flash('success','Application rejected.'); redirect('admin?page=memberships');
 }
 $q=$pdo->prepare("SELECT a.*,u.name,u.email AS user_email FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.id=?");
 $q->execute([$appId]); $app=$q->fetch();
 if (!$app) { flash('error','Application not found.'); redirect('admin'); }
 $code=$app['member_code'] ?: sprintf('BAAS-%s-%03d',date('Y'),$appId);
 $validTill=$app['valid_till'] ?: (date('Y')+1).'-12-31';
 $type=$app['membership_type'] ?? 'Premium Member';
 $to=$app['contact_email'] ?: $app['user_email'];
 $token=$app['verify_token'] ?? null; if (!$token) $token=bin2hex(random_bytes(16));
 $cardData=['name'=>$app['name'],'code'=>$code,'type'=>$type,'verify_url'=>member_verify_url($code,$token),
   'valid'=>date('d M Y',strtotime($validTill)),'city'=>$app['city'] ?: 'Birgunj, Nepal',
   'photo'=>!empty($app['photo_path']) ? BASE_PATH.'/'.$app['photo_path'] : null];
 $cardRel='uploads/cards/'.$code.'.png';
 $generated=generate_member_card_png($cardData,BASE_PATH.'/'.$cardRel);
 $sent=send_member_card_email($to,$app['name'],$cardData,$generated ? BASE_PATH.'/'.$cardRel : null);
 try {
  $q=$pdo->prepare("UPDATE membership_applications SET status='approved',reviewed_by=?,member_code=?,valid_till=?,card_path=?,card_emailed_at=?,verify_token=? WHERE id=?");
  $q->execute([user()['id'],$code,$validTill,$generated?$cardRel:null,$sent?date('Y-m-d H:i:s'):null,$token,$appId]);
 } catch (Throwable $e) {
  $q=$pdo->prepare("UPDATE membership_applications SET status='approved',reviewed_by=? WHERE id=?");
  $q->execute([user()['id'],$appId]);
 }
 if ($sent) flash('success','Approved. Premium card photo emailed to '.$to.'.');
 elseif ($generated) flash('error','Approved and card generated, but email could not be sent. Check Admin > Settings Gmail SMTP, then use Resend card email. Member can also download from dashboard.');
 else flash('error','Approved, but card image could not be generated (GD missing on server) and email was not sent with attachment. Enable GD, then Resend.');
 redirect('admin?page=memberships');
}
if ($path==='card-download') {
 require_login(); ensure_card_columns($pdo);
 $q=$pdo->prepare("SELECT a.*,u.name FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.user_id=? AND a.status='approved' ORDER BY a.id DESC LIMIT 1");
 $q->execute([user()['id']]); $app=$q->fetch();
 if (!$app) { http_response_code(404); exit('No approved membership card yet.'); }
 $code=$app['member_code'] ?: sprintf('BAAS-%s-%03d',date('Y'),$app['id']);
 $rel=$app['card_path'] ?: 'uploads/cards/'.$code.'.png';
 $token=$app['verify_token'] ?? null;
 if (!$token) { $token=bin2hex(random_bytes(16)); try { $q=$pdo->prepare('UPDATE membership_applications SET verify_token=? WHERE id=?'); $q->execute([$token,$app['id']]); } catch (Throwable $e) {} }
 if (true) {
  generate_member_card_png(['name'=>$app['name'],'code'=>$code,'type'=>$app['membership_type']??'Premium Member','verify_url'=>member_verify_url($code,$token),
    'valid'=>date('d M Y',strtotime($app['valid_till'] ?: (date('Y')+1).'-12-31')),
    'city'=>$app['city'] ?: 'Birgunj, Nepal',
    'photo'=>!empty($app['photo_path']) ? BASE_PATH.'/'.$app['photo_path'] : null],BASE_PATH.'/'.$rel);
 }
 if (!is_file(BASE_PATH.'/'.$rel)) { http_response_code(500); exit('Card image could not be generated on this server (GD missing).'); }
 header('Content-Type: image/png');
 header('Content-Disposition: attachment; filename="birgunj-all-stars-fan-card.png"');
 readfile(BASE_PATH.'/'.$rel); exit;
}
if ($path==='admin-player-save' && is_post()) {
 require_admin(); ensure_players_table($pdo);
 $name=mb_substr(trim($_POST['name']??''),0,120);
 if ($name==='') { flash('error','Player name is required.'); redirect('admin'); }
 $photoPath=null;
 if (!empty($_FILES['photo']['tmp_name']) && ($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK) {
  if (($_FILES['photo']['size']??0) > 8*1024*1024) { flash('error','Player photo must be under 8MB.'); redirect('admin'); }
  $mime=mime_content_type($_FILES['photo']['tmp_name']);
  $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
  if (!$ext) { flash('error','Player photo must be JPG, PNG or WebP.'); redirect('admin'); }
  $dir=BASE_PATH.'/uploads/players'; if (!is_dir($dir)) mkdir($dir,0755,true);
  $file='player-'.bin2hex(random_bytes(6)).'.'.$ext;
  if (move_uploaded_file($_FILES['photo']['tmp_name'],$dir.'/'.$file)) $photoPath='uploads/players/'.$file;
 }
 $q=$pdo->prepare("INSERT INTO players(name,position,shirt_number,country,photo_path,sort_order) VALUES(?,?,?,?,?,?)");
 $q->execute([$name,mb_substr(trim($_POST['position']??''),0,80),mb_substr(trim($_POST['shirt_number']??''),0,10),
   mb_substr(trim($_POST['country']??''),0,80),$photoPath,(int)($_POST['sort_order']??0)]);
 flash('success','Player added. Homepage spotlight slider now includes '.$name.'.');
 redirect('admin?page=players');
}
if ($path==='admin-player-delete' && is_post()) {
 require_admin(); ensure_players_table($pdo);
 $q=$pdo->prepare("DELETE FROM players WHERE id=?"); $q->execute([(int)($_POST['player_id']??0)]);
 flash('success','Player removed from squad.'); redirect('admin?page=players');
}
if ($path==='admin-player-toggle' && is_post()) {
 require_admin(); ensure_players_table($pdo);
 $q=$pdo->prepare("UPDATE players SET is_active=1-is_active WHERE id=?"); $q->execute([(int)($_POST['player_id']??0)]);
 flash('success','Player visibility updated.'); redirect('admin?page=players');
}
if ($path==='admin-settings' && is_post()) {
 require_admin();
 $cur=mail_config();
 $pass=trim($_POST['smtp_pass']??'');
 $cfg=[
  'from_email'=>'birgunjallstarfanclub@gmail.com',
  'from_name'=>'Birgunj All Stars Fan Club',
  'smtp_host'=>'smtp.gmail.com',
  'smtp_port'=>465,
  'smtp_user'=>strtolower(trim($_POST['smtp_user']??'birgunjallstarfanclub@gmail.com')),
  'smtp_pass'=>$pass!=='' ? preg_replace('/\s+/','',$pass) : ($cur['smtp_pass'] ?? ''),
 ];
 $dir=BASE_PATH.'/config'; if (!is_dir($dir)) mkdir($dir,0755,true);
 $written=@file_put_contents($dir.'/mail.php',"<?php\nreturn ".var_export($cfg,true).";\n");
 if ($written===false) { flash('error','Could not save settings. config folder must be writable.'); redirect('admin?page=settings'); }
 @chmod($dir.'/mail.php',0600);
 if (!empty($_POST['test_email'])) {
  $to=strtolower(trim($_POST['test_email']));
  $sent=send_site_email($to,'Test email — Birgunj All Stars Fan Club',"Namaste,\n\nGmail SMTP is working. Member cards and verification codes will be sent from birgunjallstarfanclub@gmail.com.\n\nOne Club. One Family.\n");
  flash($sent?'success':'error', $sent ? 'Settings saved. Test email sent to '.$to.'.' : 'Settings saved, but test email failed. Check the Gmail App Password (16 characters, no spaces needed) and that 2-Step Verification is on for birgunjallstarfanclub@gmail.com.');
 } else {
  flash('success','Email settings saved. Admin OTP and member email verification are now active.');
 }
 redirect('admin?page=settings');
}
if ($path==='dashboard') require_login();
if ($path==='admin') require_admin();
$known=['home','about','news','events','matches','community','squad','register','login','verify-otp','verify','dashboard','admin'];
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
?><!doctype html><html lang="<?=e(lang())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="description" content="Birgunj fan community — sport, city pride and Madhesh culture."><meta property="og:title" content="Birgunj All Stars Fan Club"><meta property="og:description" content="One city. One passion. One family."><meta property="og:type" content="website"><link rel="icon" href="<?=e(url('assets/favicon.svg'))?>" type="image/svg+xml"><title><?=e(setting($pdo,'site_name','Birgunj All Stars Fan Club'))?></title><link rel="stylesheet" href="<?=e(url('assets/style.css?v=23'))?>"></head><body>
<header class="topbar"><a class="brand" href="<?=e(url('home'))?>"><span class="club-logo" role="img" aria-label="Birgunj All Stars logo"></span><span>BIRGUNJ <b>ALL STARS</b><small>FAN COMMUNITY</small></span></a><div class="lang-switch" aria-label="Language"><?php foreach(['en'=>'EN','ne'=>'नेपाली','bho'=>'भोजपुरी','mai'=>'मैथिली'] as $code=>$label): ?><a class="<?=lang()===$code?'on':''?>" href="?lang=<?=$code?>"><?=$label?></a><?php endforeach; ?></div><button class="menu-btn" type="button" aria-expanded="false" aria-controls="main-nav">Menu</button><nav id="main-nav"><a href="<?=e(url('home'))?>"><?=t('home')?></a><a href="<?=e(url('news'))?>"><?=t('news')?></a><a href="<?=e(url('matches'))?>"><?=t('matches')?></a><a href="<?=e(url('squad'))?>">Our squad</a><a href="<?=e(url('events'))?>"><?=t('events')?></a><a href="<?=e(url('community'))?>"><?=t('community')?></a><?php if(user()): ?><a href="<?=e(url(user()['role']==='member'?'dashboard':'admin'))?>"><?=t('dashboard')?></a><?php else: ?><a href="<?=e(url('login'))?>"><?=t('login')?></a><?php endif; ?></nav><div class="nav-actions"><select aria-label="Language" onchange="location.href=location.pathname+'?lang='+this.value"><option value="en" <?=lang()==='en'?'selected':''?>>EN</option><option value="ne" <?=lang()==='ne'?'selected':''?>>ने</option><option value="bho" <?=lang()==='bho'?'selected':''?>>भोज</option><option value="mai" <?=lang()==='mai'?'selected':''?>>मै</option></select><a class="btn small primary" href="<?=e(url(user()?'logout':'login'))?>"><?=user()?t('logout'):t('join')?></a></div></header>
<?php if($msg=flash('success')): ?><div class="flash success"><?=e($msg)?></div><?php endif; ?><?php if($msg=flash('error')): ?><div class="flash"><?=e($msg)?></div><?php endif; ?>
<main>
<?php if($path==='home'): ?>
<section class="hero"><div class="hero-copy"><span class="eyebrow">BIRGUNJ • MADHESH • NEPAL</span><h1><?=t('hero_title')?></h1><p><?=t('hero_sub')?></p><div class="hero-buttons"><a class="btn primary" href="<?=e(url('login'))?>"><?=t('join')?> <span>↗</span></a><a class="btn ghost" href="<?=e(url('about'))?>"><?=t('about')?></a></div><div class="hero-note">Independent supporter community · Built with local pride</div></div><a class="hero-card" href="<?=e(url('login'))?>" aria-label="Get your membership card"><?=render_member_card(['name'=>'Your Name Here'])?><span class="hero-card-cta">Get your card &#8599;</span></a></section>
<section class="trust-strip"><span>LOCAL PRIDE</span><i></i><span>SPORTS COMMUNITY</span><i></i><span>MADHESH CULTURE</span><i></i><span>ONE FAMILY</span></section>
<section class="spotlight" id="spotlight"><span class="eyebrow">TEAM ROSTER</span><h2>PLAYER <b>SPOTLIGHT</b></h2><div class="spot-stage"><div class="spot-track"><?php foreach(spotlight_players($pdo) as $pl): ?><article class="spot-slide<?=!empty($pl['photo_path'])?' has-photo':''?>"><div class="spot-photo"><?php if(!empty($pl['photo_path'])): ?><img src="<?=e(url($pl['photo_path']))?>" alt="<?=e($pl['name'])?>"><?php else: ?>&#9917;<?php endif; ?></div><div class="spot-info"><h3 class="spot-name"><?=e($pl['name'])?></h3><p class="spot-meta"><?php if(!empty($pl['shirt_number'])): ?>#<?=e($pl['shirt_number'])?> &middot; <?php endif; ?><?=e($pl['position']?:'Birgunj All Stars')?></p><?php if(!empty($pl['country'])): ?><p class="spot-country"><?=e($pl['country'])?></p><?php endif; ?></div></article><?php endforeach; ?></div></div><div class="spot-controls"><button class="spot-btn spot-prev" type="button" aria-label="Previous player">&#8592;</button><span class="spot-count">01 / 01</span><button class="spot-btn spot-next" type="button" aria-label="Next player">&#8594;</button></div><a class="spot-cta" href="<?=e(url('squad'))?>">VIEW FULL SQUAD &#8594;</a></section>
<section class="section"><div class="section-head"><div><span class="eyebrow">THE LATEST</span><h2><?=t('latest_news')?></h2></div><a class="text-link" href="<?=e(url('news'))?>">View all ↗</a></div><div class="cards"><?php foreach($news as $n): ?><article class="content-card"><span class="tag">NEWS</span><h3><?=e($n['title'])?></h3><p><?=e(excerpt(strip_tags($n['body'])))?></p><a href="<?=e(url('article/'.$n['slug']))?>"><?=t('read_more')?> ↗</a></article><?php endforeach; if(!$news): ?><p class="muted"><?=t('no_items')?></p><?php endif; ?></div></section>
<section class="section dark-section"><div class="section-head"><div><span class="eyebrow">ON THE FIELD</span><h2><?=t('upcoming_matches')?></h2></div><a class="text-link" href="<?=e(url('matches'))?>">Match centre ↗</a></div><div class="match-list"><?php foreach($matches as $m): ?><div class="match-row"><div><span class="tag"><?=e(strtoupper($m['status']))?></span><h3>Birgunj All Stars <em>vs</em> <?=e($m['opponent'])?></h3><p><?=e($m['competition']?:'Fixture')?> · <?=e($m['venue']?:'Venue TBA')?></p></div><strong><?= $m['kickoff_at']?e(date('d M Y, H:i',strtotime($m['kickoff_at']))):'Date TBA' ?></strong></div><?php endforeach; if(!$matches): ?><p class="muted">Fixtures will appear here when verified information is added.</p><?php endif; ?></div></section>
<section class="section"><div class="section-head"><div><span class="eyebrow">MEET OFFLINE</span><h2><?=t('upcoming_events')?></h2></div></div><div class="cards"><?php foreach($events as $ev): ?><article class="content-card"><span class="tag">COMMUNITY EVENT</span><h3><?=e($ev['title'])?></h3><p><?=e(excerpt(strip_tags($ev['body'])))?></p><small><?=e($ev['event_date']?date('d M Y, H:i',strtotime($ev['event_date'])):'Date to be announced')?></small></article><?php endforeach; if(!$events): ?><p class="muted"><?=t('no_items')?></p><?php endif; ?></div></section>
<?php elseif($path==='squad'): ?><section class="page-hero"><span class="eyebrow">OUR SQUAD</span><h1>The All Stars squad</h1><p>International star power, Birgunj heart. More player cards drop here as signings are confirmed.</p></section><section class="section"><div class="squad-grid"><article class="player-card featured"><span class="pc-stripes" aria-hidden="true"></span><div class="pc-top"><span class="club-logo pc-logo"></span><span class="pc-flag">&#127475;&#127468; NIGERIA</span></div><div class="pc-silhouette" aria-hidden="true">&#9917;</div><div class="pc-info"><p class="pc-role">INTERNATIONAL STAR &middot; FORWARD</p><h2 class="pc-name">AHMED <b>MUSA</b></h2><p class="pc-meta">Nigeria international &middot; Birgunj All Stars</p><div class="pc-banner">NEXT CHAPTER: BIRGUNJ</div></div></article><?php foreach([['GOALKEEPER','&#129508;'],['DEFENCE','&#128737;'],['MIDFIELD','&#127919;']] as [$role,$icon]): ?><article class="player-card soon"><span class="pc-stripes" aria-hidden="true"></span><div class="pc-top"><span class="club-logo pc-logo"></span><span class="pc-flag" style="background:#fff">SOON</span></div><div class="pc-silhouette" aria-hidden="true"><?=$icon?></div><div class="pc-info"><p class="pc-role"><?=$role?></p><h2 class="pc-name">ANNOUNCING <b>SOON</b></h2><p class="pc-meta">Confirmed signing card drops here.</p><div class="pc-banner">GARJI BIRGUNJ &middot; JITI BIRGUNJ</div></div></article><?php endforeach; ?></div><p class="muted" style="margin-top:26px">Player announcements: <a href="https://www.instagram.com/birgunjallstarsfc" target="_blank" rel="noopener"><b>@birgunjallstarsfc</b></a></p></section>
<?php elseif($path==='about'): ?><section class="page-hero"><span class="eyebrow">WHO WE ARE</span><h1>A fan community rooted in Birgunj.</h1><p>A place for supporters to connect through sport, friendship and Madhesh's rich cultural identity.</p></section><section class="section prose"><h2>Our purpose</h2><p>Bring supporters together, celebrate the city, encourage positive participation and create a welcoming community for fans at home and abroad.</p><div class="notice">This website is an independent supporter-community platform. Do not present it as an official club channel unless written authorization has been obtained.</div><h2>Our values</h2><p>Respect · Inclusion · Local culture · Fair play · Community service</p></section>
<?php elseif($path==='news' || $path==='events'): $type=$path==='events'?'event':'news'; $items=$pdo->prepare("SELECT * FROM posts WHERE type=? AND status='published' ORDER BY created_at DESC");$items->execute([$type]); ?><section class="page-hero"><span class="eyebrow">COMMUNITY JOURNAL</span><h1><?=e(ucfirst($type))?></h1><p>Stories and updates from the supporter community.</p></section><section class="section"><div class="cards"><?php foreach($items as $item): ?><article class="content-card"><span class="tag"><?=e(strtoupper($type))?></span><h3><?=e($item['title'])?></h3><p><?=e(excerpt(strip_tags($item['body']),220))?></p><small><?=e(date('d M Y',strtotime($item['created_at'])))?></small></article><?php endforeach; ?></div></section>
<?php elseif(str_starts_with($path,'article/')): $item=$articleItem; ?><section class="section prose"><?php if($item): ?><span class="eyebrow"><?=e(strtoupper($item['type']))?></span><h1><?=e($item['title'])?></h1><p class="muted"><?=e(date('d M Y',strtotime($item['created_at'])))?></p><div><?=nl2br(e($item['body']))?></div><?php else: ?><h1>Article not found</h1><?php endif; ?></section>
<?php elseif($path==='matches'): ?><section class="page-hero"><span class="eyebrow">MATCH CENTRE</span><h1>Fixtures & predictions</h1><p>Only publish match details after verification by an authorized content manager.</p></section><section class="section"><div class="match-list"><?php foreach($allMatches as $m): ?><div class="match-row"><div><span class="tag"><?=e(strtoupper($m['status']))?></span><h3>Birgunj All Stars <em>vs</em> <?=e($m['opponent'])?></h3><p><?=e($m['competition']?:'')?></p><small><?=e($m['venue']?:'Venue TBA')?> · <?=e($m['kickoff_at']?:'Date TBA')?></small></div><?php if($m['status']==='completed'): ?><strong><?=e((string)$m['home_score'])?> - <?=e((string)$m['away_score'])?></strong><?php elseif(user()): ?><form method="post" action="<?=e(url('prediction'))?>"><?=csrf_field()?><input type="hidden" name="match_id" value="<?=$m['id']?>"><div class="score-input"><input type="number" min="0" max="20" name="home_score" placeholder="Home" required><b>:</b><input type="number" min="0" max="20" name="away_score" placeholder="Away" required></div><button class="btn small primary">Predict</button></form><?php else: ?><a href="<?=e(url('login'))?>">Login to predict</a><?php endif; ?></div><?php endforeach; if(!$allMatches): ?><p class="muted">No verified fixtures published.</p><?php endif; ?></div></section>
<?php elseif($path==='community'): ?><section class="page-hero"><span class="eyebrow">FAN ZONE</span><h1>Have your say.</h1><p>Participate in community polls. One account, one vote per poll.</p></section><section class="section"><div class="cards"><?php foreach($polls as $poll): ?><article class="content-card"><span class="tag">COMMUNITY POLL</span><h3><?=e($poll['question'])?></h3><?php if(user()): ?><form method="post" action="<?=e(url('poll-vote'))?>"><?=csrf_field()?><input type="hidden" name="poll_id" value="<?=$poll['id']?>"><label class="choice"><input type="radio" name="choice" value="A" checked> <?=e($poll['option_a'])?></label><label class="choice"><input type="radio" name="choice" value="B"> <?=e($poll['option_b'])?></label><button class="btn primary small">Vote</button></form><?php else: ?><p><a href="<?=e(url('login'))?>">Login</a> to vote.</p><?php endif; ?></article><?php endforeach; if(!$polls): ?><p class="muted">No active polls.</p><?php endif; ?></div></section>
<?php elseif($path==='register'): ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">JOIN THE COMMUNITY</span><h1>Create your account</h1><label><?=t('name')?><input name="name" required maxlength="120"></label><label><?=t('email')?><input type="email" name="email" required></label><label><?=t('phone')?><input name="phone"></label><label><?=t('password')?><input type="password" name="password" minlength="10" required></label><button class="btn primary">Create account</button><p>Already registered? <a href="<?=e(url('login'))?>">Sign in</a></p></form></section>
<?php elseif($path==='login'): ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">MEMBER ACCESS</span><h1>Welcome back.</h1><label><?=t('email')?><input type="email" name="email" required></label><label><?=t('password')?><input type="password" name="password" required></label><button class="btn primary">Sign in</button><p>New here? <a href="<?=e(url('register'))?>">Create an account</a></p></form></section>
<?php elseif($path==='verify-otp'): $otpEmail=$_SESSION['_pending_admin']['email']??($_SESSION['_pending_register']['email']??''); ?><section class="auth-wrap"><form class="auth-card" method="post"><?=csrf_field()?><span class="eyebrow">EMAIL VERIFICATION</span><h1>Enter verification code</h1><p class="muted">6-digit code <?=e($otpEmail)?> ma pathako xa. Code 10 minute samma matra chalchha.</p><label>Verification code<input class="otp-input" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required></label><button class="btn primary">Verify</button></form><form method="post" action="<?=e(url('resend-otp'))?>" style="text-align:center;margin-top:14px"><?=csrf_field()?><button class="btn ghost small">Resend code</button></form></section>
<?php elseif($path==='verify'): ensure_card_columns($pdo); $code=trim($_GET['code']??''); $token=trim($_GET['t']??''); $member=null;
if($code!==''&&$token!==''){ $q=$pdo->prepare("SELECT a.*,u.name FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.member_code=? AND a.status='approved'"); $q->execute([$code]); $row=$q->fetch(); if($row&&!empty($row['verify_token'])&&hash_equals($row['verify_token'],$token)) $member=$row; } ?>
<section class="section"><div class="verify-card"><span class="club-logo" style="width:84px;height:84px" role="img" aria-label="Birgunj All Stars Fan Club logo"></span>
<?php if($member): ?><p class="verify-ok">&#10003; GENUINE MEMBER</p>
<?php if(!empty($member['photo_path'])): ?><p><img src="<?=e(url($member['photo_path']))?>" alt=""></p><?php endif; ?>
<h1><?=e($member['name'])?></h1>
<p><b>Member ID:</b> <?=e($member['member_code'])?><br><b>Membership:</b> <?=e($member['membership_type']??'Premium Member')?><br><b>Valid till:</b> <?=e($member['valid_till']?date('d M Y',strtotime($member['valid_till'])):'')?><br><b>City:</b> <?=e($member['city']?:'Birgunj, Nepal')?></p>
<p class="muted">Yo card Birgunj All Stars Fan Club ko official website bata verify bhayo.</p>
<?php else: ?><p class="verify-bad">&#10007; CARD NOT VERIFIED</p><h1>Yo card genuine hoina</h1><p class="muted">Yo QR hamro website ko kunai approved member sanga mildaina. Card fake huna sakchha.</p><?php endif; ?>
<p><a class="btn primary small" href="<?=e(url('home'))?>">Fan club homepage</a></p></div></section>
<?php elseif($path==='dashboard'): require_login(); ensure_card_columns($pdo); $q=$pdo->prepare('SELECT * FROM membership_applications WHERE user_id=? ORDER BY id DESC');$q->execute([user()['id']]);$apps=$q->fetchAll(); $approved=null; foreach($apps as $a){ if($a['status']==='approved'){ $approved=$a; break; } } ?><section class="page-hero"><span class="eyebrow">MEMBER SPACE</span><h1><?=t('welcome')?>, <?=e(user()['name'])?></h1><p>Your supporter account, premium member card and membership applications.</p></section><section class="section"><?php if($approved): ?><div class="dashboard-card"><?=render_member_card(['name'=>user()['name'],'code'=>$approved['member_code']??'','type'=>$approved['membership_type']??'Premium Member','valid'=>!empty($approved['valid_till'])?date('d M Y',strtotime($approved['valid_till'])):'','city'=>$approved['city']??'Birgunj, Nepal','photo_url'=>!empty($approved['photo_path'])?url($approved['photo_path']):null,'verify_url'=>(!empty($approved['member_code'])&&!empty($approved['verify_token']))?member_verify_url($approved['member_code'],$approved['verify_token']):null])?><div class="card-actions"><a class="btn primary small" href="<?=e(url('card-download'))?>">Download card (PNG)</a></div><p class="muted card-hint"><?php if(!empty($approved['card_emailed_at'])): ?>Card photo emailed to <?=e($approved['contact_email']?:user()['email'])?> on <?=e(date('d M Y',strtotime($approved['card_emailed_at'])))?>.<?php else: ?>Approved! Download your card above.<?php endif; ?></p></div><?php endif; ?><div class="dashboard-grid"><div class="panel"><h2>Account</h2><p><?=e(user()['email'])?></p><p>Role: <?=e(user()['role'])?></p><a class="btn ghost" href="<?=e(url('logout'))?>">Sign out</a></div><div class="panel"><h2><?=t('apply_membership')?></h2><p class="muted">Admin approve garepachi premium card ko photo tapai ko email ma aauchha.</p><form method="post" enctype="multipart/form-data" action="<?=e(url('membership'))?>"><?=csrf_field()?><label>Email (card yahi mail ma aauchha)<input type="email" name="contact_email" value="<?=e(user()['email'])?>" required></label><label>City / country<input name="city" placeholder="Birgunj, Nepal"></label><label>Membership type<select name="membership_type"><option>Premium Member</option><option>Regular Member</option></select></label><label>Your photo (card ko lagi)<input type="file" name="photo" accept="image/*"></label><label>Why would you like to join?<textarea name="reason" rows="4"></textarea></label><button class="btn primary">Submit application</button></form><h3>Application history</h3><?php foreach($apps as $a): ?><p>Application #<?=$a['id']?> — <b><?=e($a['status'])?></b><?php if(!empty($a['member_code'])): ?> · <?=e($a['member_code'])?><?php endif; ?></p><?php endforeach; if(!$apps): ?><p class="muted">No application yet.</p><?php endif; ?></div></div></section>
<?php elseif($path==='admin'): require_admin(); ensure_card_columns($pdo); ensure_players_table($pdo);
$page=$_GET['page']??'overview'; if(!in_array($page,['overview','memberships','players','news','events','matches','polls','settings','accounts'],true)) $page='overview';
$pendingCount=(int)$pdo->query("SELECT COUNT(*) FROM membership_applications WHERE status='pending'")->fetchColumn();
$approvedCount=(int)$pdo->query("SELECT COUNT(*) FROM membership_applications WHERE status='approved'")->fetchColumn();
$memberCount=(int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$playerCount=(int)$pdo->query("SELECT COUNT(*) FROM players WHERE is_active=1")->fetchColumn();
$nav=['overview'=>'Overview','memberships'=>'Membership approval'.($pendingCount?' ('.$pendingCount.')':''),'players'=>'Squad players','news'=>'News','events'=>'Events','matches'=>'Matches','polls'=>'Polls','accounts'=>'Accounts','settings'=>'Email / SMTP settings'];
?>
<section class="page-hero admin-hero"><span class="eyebrow">CONTROL ROOM</span><h1>Admin panel</h1><p>Birgunj All Stars Fan Club — sabai control yaha bata.</p></section>
<section class="section admin-layout">
<nav class="admin-nav"><div class="admin-side-head"><span class="club-logo" style="width:54px;height:54px"></span><b>ADMIN<br>PANEL</b></div><?php foreach($nav as $k=>$label): ?><a class="<?=$page===$k?'on':''?>" href="<?=e(url('admin?page='.$k))?>"><?=e($label)?></a><?php endforeach; ?></nav>

<?php if($page==='overview'): ?>
<div class="stat-grid">
 <div class="stat-card"><b><?=$pendingCount?></b><span>Pending memberships</span></div>
 <div class="stat-card"><b><?=$approvedCount?></b><span>Approved members</span></div>
 <div class="stat-card"><b><?=$memberCount?></b><span>Total accounts</span></div>
 <div class="stat-card"><b><?=$playerCount?></b><span>Players showing</span></div>
</div>
<div class="panel"><h2>Quick actions</h2>
<p><a class="btn primary small" href="<?=e(url('admin?page=memberships'))?>">Membership approval</a>
<a class="btn ghost small" href="<?=e(url('admin?page=players'))?>">Add squad player</a>
<a class="btn ghost small" href="<?=e(url('admin?page=news'))?>">Publish news</a>
<a class="btn ghost small" href="<?=e(url('admin?page=settings'))?>">Email / SMTP settings</a></p>
<p class="muted">Email status: <?=smtp_configured()?'Gmail SMTP connected (birgunjallstarfanclub@gmail.com) — OTP active.':'<b>SMTP not set up yet.</b> Admin &gt; Email / SMTP settings ma Gmail App Password halepachi OTP + card email chalchha.'?></p>
</div>

<?php elseif($page==='memberships'):
$applications=rows($pdo,"SELECT a.*,u.name,u.email FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.status='pending' ORDER BY a.id DESC");
$approvedApps=rows($pdo,"SELECT a.*,u.name,u.email FROM membership_applications a JOIN users u ON u.id=a.user_id WHERE a.status='approved' ORDER BY a.id DESC LIMIT 50"); ?>
<div class="panel"><h2>Pending membership applications</h2>
<?php foreach($applications as $a): ?><div class="application"><b><?=e($a['name'])?></b><small><?=e($a['contact_email']?:$a['email'])?> · <?=e($a['city'])?> · <?=e($a['membership_type']??'Premium Member')?></small>
<?php if(!empty($a['photo_path'])): ?><p><img src="<?=e(url($a['photo_path']))?>" alt="" style="width:72px;height:84px;object-fit:cover;border-radius:10px;border:2px solid #ff5a00"></p><?php endif; ?>
<p><?=e($a['reason'])?></p>
<form method="post" action="<?=e(url('admin-membership'))?>"><?=csrf_field()?><input type="hidden" name="application_id" value="<?=$a['id']?>"><button class="btn small primary" name="decision" value="approved">Approve &amp; email card</button> <button class="btn small danger" name="decision" value="rejected">Reject</button></form></div><?php endforeach; ?>
<?php if(!$applications): ?><p class="muted">No pending applications.</p><?php endif; ?></div>
<div class="panel"><h2>Approved members</h2>
<?php foreach($approvedApps as $a): ?><div class="application"><b><?=e($a['name'])?></b><small><?=e($a['member_code']??'')?> · <?=e($a['contact_email']?:$a['email'])?><?php if(!empty($a['card_emailed_at'])): ?> · card emailed <?=e(date('d M Y',strtotime($a['card_emailed_at'])))?><?php else: ?> · card email not sent yet<?php endif; ?></small>
<form method="post" action="<?=e(url('admin-resend-card'))?>"><?=csrf_field()?><input type="hidden" name="application_id" value="<?=$a['id']?>"><button class="btn small ghost">Resend card email</button></form></div><?php endforeach; ?>
<?php if(!$approvedApps): ?><p class="muted">No approved members yet.</p><?php endif; ?></div>

<?php elseif($page==='players'):
$playerRows=rows($pdo,"SELECT * FROM players ORDER BY sort_order ASC,id ASC"); ?>
<div class="panel"><h2>Squad players (homepage spotlight)</h2><p class="muted">Player thapne bittikai homepage Player Spotlight slider ma aafai aauchha. Photo halda card babal dekhchha.</p>
<form method="post" enctype="multipart/form-data" action="<?=e(url('admin-player-save'))?>"><?=csrf_field()?>
<label>Player name<input name="name" required placeholder="Ahmed Musa"></label>
<label>Position<input name="position" placeholder="Forward"></label>
<label>Shirt number<input name="shirt_number" placeholder="7"></label>
<label>Country<input name="country" placeholder="Nigeria"></label>
<label>Player photo<input type="file" name="photo" accept="image/*"></label>
<label>Order (sano = pahila)<input type="number" name="sort_order" value="0"></label>
<button class="btn primary">Add player</button></form>
<?php foreach($playerRows as $pl): ?><div class="application"><b><?=e($pl['name'])?></b><small><?=e($pl['position'])?><?php if($pl['shirt_number']): ?> · #<?=e($pl['shirt_number'])?><?php endif; ?> · <?=e($pl['country'])?> · <?=$pl['is_active']?'showing':'hidden'?></small>
<form method="post" action="<?=e(url('admin-player-toggle'))?>" style="display:inline"><?=csrf_field()?><input type="hidden" name="player_id" value="<?=$pl['id']?>"><button class="btn small ghost"><?=$pl['is_active']?'Hide':'Show'?></button></form>
<form method="post" action="<?=e(url('admin-player-delete'))?>" style="display:inline" onsubmit="return confirm('Remove this player?')"><?=csrf_field()?><input type="hidden" name="player_id" value="<?=$pl['id']?>"><button class="btn small ghost">Delete</button></form></div><?php endforeach; ?>
<?php if(!$playerRows): ?><p class="muted">No players yet — homepage ma Ahmed Musa default dekhchha.</p><?php endif; ?></div>

<?php elseif(in_array($page,['news','events','matches','polls'],true)):
$kind=['news'=>'news','events'=>'event','matches'=>'match','polls'=>'poll'][$page]; ?>
<div class="panel"><h2><?=e(ucfirst($page))?></h2>
<form method="post" action="<?=e(url('admin-save'))?>"><?=csrf_field()?><input type="hidden" name="kind" value="<?=$kind?>">
<label><?= $kind==='match'?'Opponent':($kind==='poll'?'Poll question':'Title') ?><input name="title" required></label>
<?php if($kind==='news'||$kind==='event'): ?><label>Body<textarea name="body" rows="6"></textarea></label><?php endif; ?>
<?php if($kind==='event'): ?><label>Event date/time<input type="datetime-local" name="event_date"></label><?php endif; ?>
<?php if($kind==='match'): ?><label>Competition<input name="competition"></label><label>Venue<input name="venue"></label><label>Kickoff<input type="datetime-local" name="kickoff_at"></label><label>Status<select name="status"><option value="upcoming">Upcoming</option><option value="live">Live</option><option value="completed">Completed</option></select></label><?php endif; ?>
<?php if($kind==='poll'): ?><label>Option A<input name="option_a"></label><label>Option B<input name="option_b"></label><?php endif; ?>
<button class="btn primary">Publish / Save</button></form></div>

<?php elseif($page==='accounts'):
$members=rows($pdo,'SELECT id,name,email,role,created_at FROM users ORDER BY id DESC LIMIT 100'); ?>
<div class="panel"><h2>Accounts</h2><div class="table-scroll"><table><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr>
<?php foreach($members as $m): ?><tr><td><?=e($m['name'])?></td><td><?=e($m['email'])?></td><td><?=e($m['role'])?></td><td><?=e(date('d M Y',strtotime($m['created_at'])))?></td></tr><?php endforeach; ?>
</table></div></div>

<?php elseif($page==='settings'): $mc=mail_config(); ?>
<div class="panel"><h2>Email / Gmail SMTP settings</h2>
<p class="muted">Card email, member OTP ra admin OTP sabai <b>birgunjallstarfanclub@gmail.com</b> bata janchha. Tesko lagi tyo Gmail ma 2-Step Verification on garera <b>App Password</b> banaunu parchha (Google Account &gt; Security &gt; App passwords). Tyo 16-character password yaha hala — chat ma kahile napathau.</p>
<p>Status: <?=smtp_configured()?'<b>Gmail SMTP connected. OTP active xa.</b>':'<b>SMTP not set up yet.</b> Setup nagaresamma OTP aaudaina ra card email fail huna sakchha.'?></p>
<form method="post" action="<?=e(url('admin-settings'))?>"><?=csrf_field()?>
<label>Gmail address<input name="smtp_user" value="<?=e($mc['smtp_user'])?>"></label>
<label>Gmail App Password (khali chhode puranai baschha)<input type="password" name="smtp_pass" placeholder="xxxx xxxx xxxx xxxx" autocomplete="new-password"></label>
<label>Test email pathaune address (optional)<input type="email" name="test_email" placeholder="your@email.com"></label>
<button class="btn primary">Save settings</button></form></div>
<?php endif; ?>
</section>
<?php else: ?><section class="section"><h1>Page not found</h1><a href="<?=e(url('home'))?>">Return home</a></section><?php endif; ?>
</main><footer><div class="footer-inner"><div><a class="brand" href="<?=e(url('home'))?>"><span class="club-logo" role="img" aria-label="Birgunj All Stars logo"></span><span>BIRGUNJ <b>ALL STARS</b><small>FAN COMMUNITY</small></span></a><p>One city. One passion. One family.<br>Fan club: <a href="https://www.instagram.com/birgunj_as_fc_fanclub" target="_blank" rel="noopener" style="color:#e8cf9a;font-weight:700">@birgunj_as_fc_fanclub &#8599;</a><br>Main club: <a href="https://www.instagram.com/birgunjallstarsfc" target="_blank" rel="noopener" style="color:#e8cf9a;font-weight:700">@birgunjallstarsfc &#8599;</a></p></div><div class="footer-note"><?=e(setting($pdo,'authorization_notice','Independent supporter community.'))?><br>© <?=date('Y')?> Fan Community</div></div></footer><script src="<?=e(url('assets/app.js?v=6'))?>"></script></body></html>
