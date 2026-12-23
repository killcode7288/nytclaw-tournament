<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin-layout.php';

// "/admin" without the last slash would break every relative link below.
if (preg_match('~/admin$~', (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH))) {
    redirect('admin/');
}
if (!admin_exists()) {
    redirect('setup.php');
}
$admin = require_admin();

$filter = $_GET['status'] ?? '';
$filter = is_string($filter) && isset(STATUSES[$filter]) ? $filter : '';

$counts = array_fill_keys(array_keys(STATUSES), 0);
foreach (run('SELECT status, COUNT(*) AS n FROM registrations GROUP BY status') as $row) {
    $counts[$row['status']] = (int) $row['n'];
}
$total = array_sum($counts);
$max   = (int) cfg('event.max_players');
$taken = $counts['pending'] + $counts['approved'];

$players = $filter
    ? run('SELECT * FROM registrations WHERE status = ? ORDER BY id DESC', [$filter])->fetchAll()
    : run('SELECT * FROM registrations ORDER BY id DESC')->fetchAll();

$actions = ['approved' => 'Approve', 'pending' => 'Pending', 'rejected' => 'Reject'];

/** The part of the page that Refresh replaces. */
function records(array $players, array $counts, int $total, int $taken, int $max, string $filter, array $actions): void
{
    ?>
<div id="records">
  <dl class="totals">
    <div class="main"><dt>Total registered</dt><dd><?= $total ?></dd></div>
    <div><dt>Places taken</dt><dd><?= $taken ?> of <?= $max ?></dd></div>
    <div><dt>Pending</dt><dd class="is-pending"><?= $counts['pending'] ?></dd></div>
    <div><dt>Approved</dt><dd class="is-approved"><?= $counts['approved'] ?></dd></div>
    <div><dt>Rejected</dt><dd class="is-rejected"><?= $counts['rejected'] ?></dd></div>
  </dl>

  <nav class="filters" aria-label="Filter players">
    <a href="./" <?= $filter === '' ? 'aria-current="page"' : '' ?>>All <?= $total ?></a>
    <?php foreach (STATUSES as $key => $label): ?>
      <a href="?status=<?= $key ?>" <?= $filter === $key ? 'aria-current="page"' : '' ?>><?= $label ?> <?= $counts[$key] ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if (!$players): ?>
    <p class="empty"><?= $total ? 'No ' . strtolower(STATUSES[$filter] ?? '') . ' registrations right now.' : 'No one has registered yet. Share the tournament page to get your first player.' ?></p>
  <?php else: ?>
  <table>
    <thead><tr><th scope="col">Fortnite username</th><th scope="col">Payment method</th><th scope="col">Transaction reference</th><th scope="col">Registered</th><th scope="col">Payment</th><th scope="col">Change to</th></tr></thead>
    <tbody>
    <?php foreach ($players as $p): ?>
      <tr data-search="<?= e(lower($p['username'] . ' ' . $p['reference'])) ?>">
        <th scope="row"><?= e($p['username']) ?></th>
        <td data-label="Method"><?= e($p['payment_method']) ?></td>
        <td data-label="Reference" class="ref"><?= e($p['reference']) ?></td>
        <td data-label="Registered"><?= e(show_time($p['created_at'])) ?></td>
        <td data-label="Payment"><strong class="is-<?= e($p['status']) ?>"><?= e(STATUSES[$p['status']] ?? $p['status']) ?></strong></td>
        <td class="actions">
          <form method="post" action="action.php">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <input type="hidden" name="filter" value="<?= e($filter) ?>">
            <?php foreach ($actions as $status => $label): if ($status !== $p['status']): ?>
              <button class="act <?= $status ?>" name="status" value="<?= $status ?>" aria-label="<?= $label ?> <?= e($p['username']) ?>"><?= $label ?></button>
            <?php endif; endforeach; ?>
            <?php if ($p['status'] === 'rejected'): ?>
              <button class="act delete" name="status" value="delete" data-confirm="Delete <?= e($p['username']) ?> for good? This cannot be undone." aria-label="Delete <?= e($p['username']) ?>">Delete</button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="empty" id="no-match" hidden>No player matches that search.</p>
  <?php endif; ?>
</div>
    <?php
}

if (isset($_GET['partial'])) {
    security_headers();
    records($players, $counts, $total, $taken, $max, $filter, $actions);
    exit;
}

admin_head('Players');
admin_top($admin);
?>
<main class="dash">
  <div class="title-row">
    <h1>Players</h1>
    <div class="tools">
      <label class="sr" for="search">Search username or reference</label>
      <input id="search" type="search" placeholder="Search username or reference" autocomplete="off" hidden>
      <a class="button quiet" id="refresh" href="">Refresh</a>
    </div>
  </div>
  <?php show_flash(); ?>
  <?php records($players, $counts, $total, $taken, $max, $filter, $actions); ?>
</main>
</body></html>
