<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scores.php';
start_session();
security_headers();

$start  = event_start();
$max    = (int) cfg('event.max_players');
$left   = max(0, $max - places_taken());
$state  = registration_state();
$stage  = stage();
$fee    = cfg('event.entry_fee');
$zone   = $start->format('T');

$form   = $_SESSION['form'] ?? null;
$done   = $_SESSION['done'] ?? null;
$status = $_SESSION['status_reply'] ?? null;
unset($_SESSION['form'], $_SESSION['done'], $_SESSION['status_reply']);

$old = function (string $key) use ($form) { return e($form['input'][$key] ?? ''); };
$bad = function (string $key) use ($form) {
    return ($form['field'] ?? '') === $key ? ' aria-invalid="true" aria-describedby="form-error"' : '';
};
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#07030d">
<meta name="description" content="NYT CLAW <?= e(cfg('event.name')) ?>, <?= e($start->format('j F Y')) ?>. <?= (int) cfg('event.matches') ?> matches, <?= $max ?> players, <?= e($fee) ?> entry.">
<title>NYT CLAW Fortnite Solo Tournament</title>
<link rel="icon" href="<?= asset('icon.svg') ?>" type="image/svg+xml">
<link rel="preload" href="assets/fonts/anybody.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('base.css') ?>">
<link rel="stylesheet" href="<?= asset('site.css') ?>">
<script src="<?= asset('site.js') ?>" defer></script>
</head>
<body>
<a class="skip" href="#register">Skip to registration</a>

<header class="hero">
  <div class="wrap">
    <h1>
      <span class="wordmark"><span>NYT</span> <span>CLAW</span>
        <svg class="slashes" viewBox="0 0 1000 400" preserveAspectRatio="none" aria-hidden="true" focusable="false">
          <g class="slash"><path class="gap" d="M452 -20C400 120 330 270 214 424C352 296 440 140 474 -14Z"/><path class="light" d="M458 0C408 130 342 262 240 396C350 280 432 140 466 4Z"/></g>
          <g class="slash"><path class="gap" d="M612 -44C560 110 478 288 350 452C504 312 604 130 640 -38Z"/><path class="light" d="M620 -20C568 120 490 280 378 424C500 298 594 130 631 -16Z"/></g>
          <g class="slash"><path class="gap" d="M768 -20C716 120 640 270 528 424C664 296 756 140 792 -14Z"/><path class="light" d="M775 0C724 130 652 262 553 396C662 280 748 140 783 4Z"/></g>
        </svg>
      </span>
      <span class="event-name"><?= e(cfg('event.name')) ?></span>
    </h1>

    <div class="hero-foot">
      <div>
        <p class="when"><time datetime="<?= e($start->format('c')) ?>"><?= e($start->format('l j F Y')) ?><br><?= e($start->format('g:i A') . ' ' . $zone) ?></time></p>
        <?php if ($stage): ?>
          <a class="button" href="#leaderboard"><?= is_live($stage) ? 'Watch the live leaderboard' : 'See the final results' ?></a>
        <?php elseif ($state === 'open'): ?>
          <a class="button" href="#register">Register for <?= e($fee) ?></a>
        <?php elseif ($state === 'full'): ?>
          <p class="sold-out">All <?= $max ?> places are taken</p>
        <?php else: ?>
          <p class="sold-out">Registration has closed</p>
        <?php endif; ?>
      </div>
      <div class="countdown" id="countdown" role="timer" data-start="<?= $start->getTimestamp() ?>" data-now="<?= time() ?>">
        <p class="countdown-title">Starts in</p>
        <dl>
          <div><dd data-unit="d">--</dd><dt>days</dt></div>
          <div><dd data-unit="h">--</dd><dt>hours</dt></div>
          <div><dd data-unit="m">--</dd><dt>minutes</dt></div>
          <div><dd data-unit="s">--</dd><dt>seconds</dt></div>
        </dl>
      </div>
    </div>
  </div>
</header>

<main>
  <section class="facts" aria-label="Event details">
    <dl class="wrap">
      <div><dt>Entry fee</dt><dd><?= e($fee) ?></dd></div>
      <div><dt>Format</dt><dd>Solo, <?= (int) cfg('event.matches') ?> matches</dd></div>
      <div><dt>Player limit</dt><dd><?= $max ?></dd></div>
      <div><dt>Places left</dt><dd id="places-left"><?= $left ?></dd></div>
    </dl>
  </section>

  <?php if ($stage): ?><section class="wrap section board" id="leaderboard"><?php show_leaderboard(); ?></section><?php endif; ?>

  <section class="wrap section prizes">
    <div class="section-head">
      <h2>Prizes</h2>
      <p>The winner is the player with the highest total points across all <?= (int) cfg('event.matches') ?> matches.</p>
    </div>
    <ol class="podium">
      <?php foreach (cfg('prizes') as $prize): ?>
        <li>
          <span class="amount"><?= e($prize['amount']) ?> <small><?= e($prize['unit']) ?></small></span>
          <span class="step"><?= e($prize['place']) ?></span>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <section class="wrap section rules">
    <h2>Rules and format</h2>
    <ul>
      <?php foreach (cfg('rules') as $rule): ?><li><?= e($rule) ?></li><?php endforeach; ?>
    </ul>
  </section>

  <?php if (!$stage): ?><section class="wrap section board early" id="leaderboard"><?php show_leaderboard(); ?></section><?php endif; ?>

  <section class="entry" id="register">
    <div class="wrap section entry-grid">
      <div class="pay">
        <h2>1. Pay the entry fee</h2>
        <p>Send <strong><?= e($fee) ?></strong> to <strong><?= e(cfg('payment.recipient')) ?></strong> on either network. Check the name before you confirm.</p>
        <ul class="numbers">
          <?php foreach (cfg('payment.methods') as $method => $number): ?>
            <li>
              <span><?= e($method) ?></span>
              <strong><?= e($number) ?></strong>
              <button type="button" class="copy" data-copy="<?= e($number) ?>" aria-label="Copy <?= e($method) ?> number" hidden>Copy</button>
            </li>
          <?php endforeach; ?>
        </ul>
        <p>Keep the payment message. You need the transaction reference for the next step.</p>
      </div>

      <div class="form-side">
        <h2>2. Register your entry</h2>
        <div class="done" id="done" tabindex="-1" <?= $done ? '' : 'hidden' ?>>
          <h3>You are registered, <span id="done-name"><?= e($done['username'] ?? '') ?></span></h3>
          <p>Your entry is saved and your payment is <strong>pending</strong>. Your place is confirmed once the payment has been checked and approved.</p>
          <a class="button whatsapp" id="done-link" href="<?= e($done['whatsapp'] ?? whatsapp_link()) ?>" target="_blank" rel="noopener">Send confirmation on WhatsApp</a>
          <p class="small">This sends your username and reference to support, so they can reach you with match details.</p>
        </div>

        <?php if ($state === 'open'): ?>
        <form id="register-form" method="post" action="register.php" <?= $done ? 'hidden' : '' ?>>
          <?= csrf_field() ?>
          <p class="trap" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></p>

          <label for="username">Fortnite username</label>
          <input id="username" name="username" minlength="3" maxlength="40" required autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="Your Epic display name" value="<?= $old('username') ?>"<?= $bad('username') ?>>

          <fieldset>
            <legend>Paid with</legend>
            <div class="choices">
              <?php foreach (array_keys(cfg('payment.methods')) as $method): ?>
                <label><input type="radio" name="payment_method" value="<?= e($method) ?>" required <?= $old('payment_method') === e($method) ? 'checked' : '' ?>> <span><?= e($method) ?></span></label>
              <?php endforeach; ?>
            </div>
          </fieldset>

          <label for="reference">Transaction reference</label>
          <input id="reference" name="reference" minlength="4" maxlength="60" required autocomplete="off" spellcheck="false" placeholder="From your payment message" value="<?= $old('reference') ?>"<?= $bad('reference') ?>>

          <p class="small">Your username appears on the public leaderboard once your payment is approved.</p>
          <p class="error" id="form-error" role="alert"><?= e($form['error'] ?? '') ?></p>
          <button class="button" type="submit">Register</button>
        </form>
        <?php elseif (!$done): ?>
          <p><?= $state === 'full' ? 'All ' . $max . ' places are taken. A place opens again if an entry is rejected, so check back or message support.' : 'Registration has closed because the tournament has started.' ?></p>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <section class="wrap section lower">
    <div id="status">
      <h2>Check your entry</h2>
      <p>See whether your payment has been approved.</p>
      <form id="status-form" method="post" action="status.php">
        <?= csrf_field() ?>
        <label for="status-username">Fortnite username</label>
        <input id="status-username" name="username" maxlength="40" required autocomplete="off" autocapitalize="none" spellcheck="false">
        <label for="status-reference">Transaction reference</label>
        <input id="status-reference" name="reference" maxlength="60" required autocomplete="off" spellcheck="false">
        <button class="button quiet" type="submit">Check entry</button>
        <p class="status-reply" id="status-reply" role="status" data-status="<?= e($status['status'] ?? ($status ? 'error' : '')) ?>"><?= e($status['message'] ?? $status['error'] ?? '') ?></p>
      </form>
    </div>
    <div>
      <h2>Need help?</h2>
      <p>Message tournament support about payments, usernames or match details.</p>
      <a class="button whatsapp" href="<?= e(whatsapp_link('Hello, I need help with the NYT CLAW tournament.')) ?>" target="_blank" rel="noopener">Message support on WhatsApp</a>
    </div>
  </section>
</main>

<footer>
  <div class="wrap">
    <p>This event is not sponsored, endorsed, or administered by Epic Games, Inc. The information you submit goes to the event organizer and not to Epic Games, Inc.</p>
    <p>© <?= date('Y') ?> NYT CLAW Tournament <a href="admin/">Admin</a></p>
  </div>
</footer>
</body>
</html>
