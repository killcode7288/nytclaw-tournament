<?php
/** Every admin can set which match is live and enter scores. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin-layout.php';
require __DIR__ . '/../includes/scores.php';
$admin = require_admin();

$match = (int) ($_POST['match'] ?? $_GET['match'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $saved = [];
    $error = '';
    try {
        if (!csrf_ok()) {
            throw new UserError('This page was open for too long. Reload it and try again.');
        }
        if (post_text('do') === 'stage') {
            $new = (int) post_text('stage');
            if ($new < 0 || $new > match_count() + 1) {
                throw new UserError('Choose one of the listed stages.');
            }
            run("UPDATE settings SET value = ? WHERE name = 'stage'", [(string) $new]);
            $message = 'The site now shows: ' . stage_name($new) . '.';
            if (is_live($new)) {
                $match = $new;
            }
        } else {
            $id = (int) post_text('id');
            $fields = array_intersect_key($_POST, ['placement' => 1, 'eliminations' => 1]);
            $player = save_score($id, $match, array_filter($fields, 'is_string'));
            $message = 'Saved ' . $player['username'] . ', match ' . $match . '.';
            foreach (leaderboard() as $p) {
                $saved[$p['id']] = ['points' => $p['matches'][$match]['points'] ?? null, 'total' => $p['total'], 'rank' => $p['rank']];
            }
        }
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
    if (wants_json()) {
        send_json($error ? ['error' => $error] : ['message' => $message, 'players' => $saved], $error ? 422 : 200);
    }
    flash($error ?: $message, $error ? 'bad' : 'good');
    redirect('scores.php?match=' . $match);
}

$stage = stage();
if ($match < 1 || $match > match_count()) {
    $match = is_live($stage) ? $stage : ($stage ? match_count() : 1);
}
$players = leaderboard();
usort($players, function ($a, $b) { return strcasecmp($a['username'], $b['username']); });

admin_head('Scores');
admin_top($admin);
?>
<main class="dash scores">
  <div class="title-row">
    <h1>Scores</h1>
    <div class="tools">
      <label class="sr" for="search">Search username</label>
      <input id="search" type="search" placeholder="Search username" autocomplete="off" hidden>
      <a class="button quiet" href="scores.php?match=<?= $match ?>">Refresh</a>
    </div>
  </div>
  <?php show_flash(); ?>

  <form class="stage" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="stage">
    <input type="hidden" name="match" value="<?= $match ?>">
    <label for="stage">What the site shows now</label>
    <select id="stage" name="stage">
      <?php for ($s = 0; $s <= match_count() + 1; $s++): ?>
        <option value="<?= $s ?>" <?= $s === $stage ? 'selected' : '' ?>><?= e(stage_name($s)) ?></option>
      <?php endfor; ?>
    </select>
    <button class="button" type="submit">Update site</button>
    <p>Registration closes once match 1 is live.</p>
  </form>

  <nav class="filters" aria-label="Match to score">
    <?php for ($m = 1; $m <= match_count(); $m++): ?>
      <a href="?match=<?= $m ?>" <?= $m === $match ? 'aria-current="page"' : '' ?>>Match <?= $m ?></a>
    <?php endfor; ?>
  </nav>

  <?php if (!$players): ?>
    <p class="empty">No approved players yet. Approve a payment on the Players page and the player appears here.</p>
  <?php else: ?>
  <table id="score-table">
    <thead><tr><th scope="col">Player</th><th scope="col">Finishing place</th><th scope="col">Eliminations</th><th scope="col">Match <?= $match ?> points</th><th scope="col">Total</th><th scope="col">Rank</th><th scope="col"><span class="sr">Save</span></th></tr></thead>
    <tbody>
    <?php foreach ($players as $p): $s = $p['matches'][$match] ?? null; $f = 's' . $p['id']; ?>
      <tr data-id="<?= $p['id'] ?>" data-search="<?= e(lower($p['username'])) ?>">
        <th scope="row"><?= e($p['username']) ?></th>
        <td data-label="Place"><input form="<?= $f ?>" name="placement" type="number" inputmode="numeric" min="1" max="100" value="<?= $s['placement'] ?? '' ?>" aria-label="Finishing place for <?= e($p['username']) ?>"></td>
        <td data-label="Eliminations"><input form="<?= $f ?>" name="eliminations" type="number" inputmode="numeric" min="0" max="99" value="<?= $s['eliminations'] ?? '' ?>" aria-label="Eliminations for <?= e($p['username']) ?>"></td>
        <td data-label="Match points" data-cell="points"><?= $s['points'] ?? '–' ?></td>
        <td data-label="Total" data-cell="total"><?= $p['total'] ?></td>
        <td data-label="Rank" data-cell="rank"><?= $p['rank'] ?? '–' ?></td>
        <td class="save">
          <form id="<?= $f ?>" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="score">
            <input type="hidden" name="match" value="<?= $match ?>">
            <input type="hidden" name="id" value="<?= $p['id'] ?>">
            <button class="act" type="submit">Save</button>
          </form>
          <span class="row-state" role="status"></span>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="empty" id="no-match" hidden>No player matches that search.</p>
  <?php endif; ?>

  <section class="points-used">
    <h2>Points used</h2>
    <p><?= e(implode(', ', scoring_lines())) ?>. Lower places earn 0.</p>
  </section>
</main>
</body></html>
