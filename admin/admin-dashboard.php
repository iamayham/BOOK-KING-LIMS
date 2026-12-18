<?php
declare(strict_types=1);
require __DIR__ . '/auth.php';
require dirname(__DIR__) . '/includes/dashboard_icons.php';

function dash_escape(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$stats = $loans = $branches = [];
$loadError = false;
try {
    $stats = $pdo->query("
        SELECT (SELECT COUNT(*) FROM books) AS books,
               (SELECT COUNT(*) FROM users) AS members,
               (SELECT COUNT(*) FROM borrowed_books WHERE return_date IS NULL) AS active,
               (SELECT COUNT(*) FROM borrowed_books WHERE return_date IS NULL AND due_date < CURRENT_DATE()) AS overdue
    ")->fetch();
    $loans = $pdo->query("
        SELECT b.title, u.FirstName, u.LastName, bb.due_date,
               (bb.due_date < CURRENT_DATE()) AS overdue
        FROM borrowed_books bb
        JOIN users u ON u.user_id = bb.user_id
        JOIN books b ON b.book_id = bb.book_id
        WHERE bb.return_date IS NULL
        ORDER BY bb.due_date ASC, bb.id ASC
        LIMIT 6
    ")->fetchAll();
    $branches = $pdo->query("
        SELECT branch_name, branch_location FROM branches ORDER BY branch_name LIMIT 4
    ")->fetchAll();
} catch (PDOException $e) {
    error_log('Bookking dashboard could not load: ' . $e->getMessage());
    $loadError = true;
}

$name = trim((string) ($_SESSION['admin_first_name'] ?? ''));
$nav = [
    'Workspace' => [
        ['Overview', 'admin-dashboard.php', 'grid'],
        ['Catalog', 'catalog.php', 'catalog'],
        ['Circulation', 'borrowers-management.php', 'loan'],
        ['Books', 'book-management.php', 'book'],
        ['Members', 'user-management.php', 'people'],
        ['Branches', 'branch-management.php', 'branch'],
    ],
    'Settings' => [
        ['Administrators', 'admin-manage.php', 'shield'],
        ['My profile', 'admin-profile.php', 'profile'],
    ],
];
$tiles = [
    ['Catalog titles', 'books', 'catalog', 'catalog.php'],
    ['Registered members', 'members', 'people', 'user-management.php'],
    ['Active loans', 'active', 'loan', 'borrowers-management.php'],
    ['Overdue loans', 'overdue', 'alert', 'borrowers-management.php'],
];
$active = (int) ($stats['active'] ?? 0);
$overdue = (int) ($stats['overdue'] ?? 0);
$onTime = max(0, $active - $overdue);
$overdueShare = $active ? 100 * $overdue / $active : 0;

function dash_nav(array $groups, string $class): void {
    echo '<nav class="' . dash_escape($class) . '" aria-label="Library workspace">';
    foreach ($groups as $label => $links) {
        echo '<p class="desk-nav-label">' . dash_escape($label) . '</p>';
        foreach ($links as [$text, $href, $icon]) {
            $current = $href === 'admin-dashboard.php' ? ' aria-current="page"' : '';
            echo '<a href="' . dash_escape($href) . '"' . $current . '>' .
                bk_dashboard_icon($icon) . '<span>' . dash_escape($text) . '</span></a>';
        }
    }
    echo '<a class="desk-signout" href="admin-logout.php">' . bk_dashboard_icon('logout') . '<span>Sign out</span></a></nav>';
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php $SITE_ICON_BASE = '../'; require dirname(__DIR__) . '/includes/site_head_icons.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Overview · Bookking</title>
    <link rel="stylesheet" href="../assets/css/dashboard-workspace.css?v=1">
</head>
<body class="desk-body">
<a class="desk-skip" href="#overview">Skip to content</a>
<div class="desk-frame">
    <aside class="desk-sidebar">
        <a href="admin-dashboard.php" class="desk-brand"><?= bk_dashboard_icon('mark') ?><span>Bookking<small>Library workspace</small></span></a>
        <?php dash_nav($nav, 'desk-nav'); ?>
    </aside>
    <main id="overview" class="desk-main">
        <header class="desk-top">
            <span class="desk-crumb"><span>Workspace</span><span aria-hidden="true">/</span><strong>Overview</strong></span>
            <a class="desk-brand desk-mobile-brand" href="admin-dashboard.php"><?= bk_dashboard_icon('mark') ?><span>Bookking</span></a>
            <a class="desk-account" href="admin-profile.php"><?= bk_dashboard_icon('profile') ?><span><?= dash_escape($name ?: 'Admin') ?></span></a>
            <details class="desk-mobile-menu">
                <summary aria-label="Workspace menu"><?= bk_dashboard_icon('menu') ?></summary>
                <?php dash_nav($nav, 'desk-nav'); ?>
            </details>
        </header>
        <div class="desk-wrap">
            <section class="desk-intro" aria-labelledby="overview-title">
                <div><p class="desk-eyebrow">LIBRARY ADMINISTRATION</p><h1 id="overview-title">Library overview</h1><p>See what is on loan, what is overdue, and where to go next.</p></div>
                <a class="desk-primary" href="add-book.php"><?= bk_dashboard_icon('plus') ?> Add a book</a>
            </section>
            <?php if ($loadError): ?>
                <p class="desk-message" role="status">Some library data could not load. Refresh the page to try again.</p>
            <?php endif; ?>
            <div class="desk-tiles" aria-label="Library totals">
                <?php foreach ($tiles as [$label, $key, $icon, $href]): ?>
                    <a class="desk-tile <?= $key === 'overdue' && $overdue ? 'desk-tile-attention' : '' ?>" href="<?= dash_escape($href) ?>">
                        <span class="desk-tile-head"><span class="desk-icon"><?= bk_dashboard_icon($icon) ?></span><?= bk_dashboard_icon('arrow') ?></span>
                        <strong><?= isset($stats[$key]) ? number_format((int) $stats[$key]) : '—' ?></strong>
                        <span><?= dash_escape($label) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="desk-content">
                <section class="desk-panel" aria-labelledby="loans-title">
                    <div class="desk-panel-head"><div><h2 id="loans-title">Due next</h2><p>Active loans sorted by due date.</p></div><a class="desk-text-link" href="borrowers-management.php">All loans <?= bk_dashboard_icon('arrow') ?></a></div>
                    <?php if ($loans): ?>
                        <div class="desk-loan-table" role="table" aria-label="Upcoming and overdue loans">
                            <div class="desk-loan-header desk-loan-row" role="row"><span role="columnheader">Book / Member</span><span role="columnheader">Due date</span><span role="columnheader">Status</span></div>
                            <?php foreach ($loans as $loan): ?>
                                <?php $due = new DateTimeImmutable($loan['due_date']); ?>
                                <div class="desk-loan-row" role="row">
                                    <span class="desk-loan-book" role="cell"><strong><?= dash_escape($loan['title']) ?></strong><small><?= dash_escape(trim($loan['FirstName'] . ' ' . $loan['LastName'])) ?></small></span>
                                    <time role="cell" datetime="<?= $due->format('Y-m-d') ?>"><?= $due->format('M j, Y') ?></time>
                                    <span role="cell"><span class="desk-status <?= $loan['overdue'] ? 'desk-status-late' : '' ?>"><?= $loan['overdue'] ? 'Overdue' : 'On time' ?></span></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="desk-empty"><?= $loadError ? 'Loan details are temporarily unavailable.' : 'There are no active loans right now.' ?></p>
                    <?php endif; ?>
                </section>
                <div class="desk-side-panels">
                    <section class="desk-panel desk-pad" aria-labelledby="circulation-title">
                        <h2 id="circulation-title">Circulation</h2><p>Current loans by status.</p>
                        <?php if (isset($stats['active'])): ?>
                            <div class="desk-bar<?= $active ? '' : ' desk-bar-empty' ?>" aria-hidden="true"><span style="width:<?= number_format($overdueShare, 2, '.', '') ?>%"></span></div>
                            <dl class="desk-breakdown"><div><dt>On time</dt><dd><?= number_format($onTime) ?></dd></div><div><dt>Overdue</dt><dd><?= number_format($overdue) ?></dd></div></dl>
                        <?php else: ?><p class="desk-empty">Counts are temporarily unavailable.</p><?php endif; ?>
                    </section>
                    <section class="desk-panel desk-pad" aria-labelledby="branches-title">
                        <div class="desk-branch-heading"><h2 id="branches-title">Branches</h2><a class="desk-text-link" href="branch-management.php">Manage <?= bk_dashboard_icon('arrow') ?></a></div>
                        <?php if ($branches): ?>
                            <ul class="desk-branches"><?php foreach ($branches as $branch): ?><li><span class="desk-icon"><?= bk_dashboard_icon('branch') ?></span><div><strong><?= dash_escape($branch['branch_name']) ?></strong><small><?= dash_escape($branch['branch_location']) ?></small></div></li><?php endforeach; ?></ul>
                        <?php else: ?><p class="desk-empty"><?= $loadError ? 'Branch details are temporarily unavailable.' : 'No branches have been added.' ?></p><?php endif; ?>
                    </section>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>
