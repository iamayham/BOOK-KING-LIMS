<?php
require_once dirname(__DIR__) . '/helpers/session_bootstrap.php';
bk_session_start();

// Check if user is logged in (accept numeric string from DB/session encode)
$uid = $_SESSION['user_id'] ?? null;
if ($uid === null || $uid === '' || (int) $uid <= 0) {
    bk_finish_redirect(bk_absolute_url('index.php'));
}

// Include database connection
$pdo = require '../database/db_connection.php';

require dirname(__DIR__) . '/includes/dashboard_icons.php';

function member_escape(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Get the logged-in user's full name with null coalescing operator
$firstName = $_SESSION['first_name'] ?? 'User';
$lastName = $_SESSION['last_name'] ?? '';
$userFullName = trim($firstName . ' ' . $lastName);

// Get user's profile picture from database
try {
    $stmt = $pdo->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $profilePicture = $stmt->fetchColumn();
    $_SESSION['profile_picture'] = $profilePicture; // Update session with latest picture
} catch (PDOException $e) {
    error_log("Error fetching profile picture: " . $e->getMessage());
    $profilePicture = 'default.jpg';
}

// Get borrow and return counts
try {
    // Get total borrows count
    $stmtBorrows = $pdo->prepare("SELECT COUNT(*) FROM borrowed_books WHERE user_id = ?");
    $stmtBorrows->execute([$_SESSION['user_id']]);
    $totalBorrows = $stmtBorrows->fetchColumn();

    // Get total returns count
    $stmtReturns = $pdo->prepare("SELECT COUNT(*) FROM borrowed_books WHERE user_id = ? AND return_date IS NOT NULL");
    $stmtReturns->execute([$_SESSION['user_id']]);
    $totalReturns = $stmtReturns->fetchColumn();

    // Get total books count
    $stmtBooks = $pdo->prepare("SELECT COUNT(*) FROM books");
    $stmtBooks->execute();
    $totalBooks = $stmtBooks->fetchColumn();
} catch (PDOException $e) {
    $totalBorrows = 0;
    $totalReturns = 0;
    $totalBooks = 0;
}

$recommendedBooks = [];
$recommendationError = false;
try {
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    // Real recommendations:
    // 1) Prefer books matching the user's borrowed authors/types
    // 2) Exclude books this user already borrowed before
    // 3) Use overall borrow popularity as fallback ranking
    $stmt = $pdo->prepare("
        SELECT
            b.*,
            CASE
                WHEN EXISTS (
                    SELECT 1 FROM borrowed_books bb
                    WHERE bb.book_id = b.book_id
                    AND bb.return_date IS NULL
                ) THEN 'Unavailable'
                ELSE 'Available'
            END AS availability,
            COALESCE(pop.popularity_score, 0) AS popularity_score,
            CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM borrowed_books ubb
                    INNER JOIN books ub ON ub.book_id = ubb.book_id
                    WHERE ubb.user_id = :uid_author
                      AND ub.author = b.author
                      AND ub.author IS NOT NULL
                      AND ub.author <> ''
                ) THEN 1
                ELSE 0
            END AS author_match,
            CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM borrowed_books ubb
                    INNER JOIN books ub ON ub.book_id = ubb.book_id
                    WHERE ubb.user_id = :uid_type
                      AND ub.type = b.type
                      AND ub.type IS NOT NULL
                      AND ub.type <> ''
                ) THEN 1
                ELSE 0
            END AS type_match
        FROM books b
        LEFT JOIN (
            SELECT book_id, COUNT(*) AS popularity_score
            FROM borrowed_books
            GROUP BY book_id
        ) pop ON pop.book_id = b.book_id
        WHERE b.book_id NOT IN (
            SELECT book_id
            FROM borrowed_books
            WHERE user_id = :uid_exclude
        )
        ORDER BY
            author_match DESC,
            type_match DESC,
            popularity_score DESC,
            b.book_id DESC
        LIMIT 24
    ");
    $stmt->execute([
        'uid_author' => $userId,
        'uid_type' => $userId,
        'uid_exclude' => $userId
    ]);
    $recommendedBooks = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // If user already borrowed almost everything, fall back to a
    // popular + recent mix from all books so the panel stays filled.
    if (count($recommendedBooks) < 24) {
        $remainingSlots = max(0, 24 - count($recommendedBooks));
        $excludeIds = array_map(
            static function ($book) {
                return (int) ($book['book_id'] ?? 0);
            },
            $recommendedBooks
        );

        $fallbackQuery = "
            SELECT
                b.*,
                CASE
                    WHEN EXISTS (
                        SELECT 1 FROM borrowed_books bb
                        WHERE bb.book_id = b.book_id
                          AND bb.return_date IS NULL
                    ) THEN 'Unavailable'
                    ELSE 'Available'
                END AS availability,
                COALESCE(pop.popularity_score, 0) AS popularity_score
            FROM books b
            LEFT JOIN (
                SELECT book_id, COUNT(*) AS popularity_score
                FROM borrowed_books
                GROUP BY book_id
            ) pop ON pop.book_id = b.book_id
        ";

        $conditions = [];
        $params = [];
        if (!empty($excludeIds)) {
            $placeholders = implode(',', array_fill(0, count($excludeIds), '?'));
            $conditions[] = "b.book_id NOT IN ($placeholders)";
            $params = array_merge($params, $excludeIds);
        }

        if (!empty($conditions)) {
            $fallbackQuery .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $fallbackQuery .= ' ORDER BY popularity_score DESC, b.book_id DESC LIMIT ' . (int) $remainingSlots;

        $stmtFallback = $pdo->prepare($fallbackQuery);
        $stmtFallback->execute($params);
        $fallbackBooks = $stmtFallback->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($fallbackBooks)) {
            $recommendedBooks = array_merge($recommendedBooks, $fallbackBooks);
        }
    }
} catch (PDOException $e) {
    $recommendationError = true;
    error_log('Bookking recommendations could not load: ' . $e->getMessage());
}
$memberTiles = [
    ['Currently borrowed', max(0, (int) $totalBorrows - (int) $totalReturns), 'loan', 'user-return-books.php?tab=borrowed'],
    ['Books returned', $totalReturns, 'book', 'user-return-books.php?tab=returned'],
    ['Catalog titles', $totalBooks, 'catalog', 'user-borrow-books.php'],
];
function member_nav(): void {
    echo '<nav class="desk-nav" aria-label="Library navigation"><p class="desk-nav-label">Library</p>';
    foreach ([
        ['Home', 'user-dashboard.php', 'grid'],
        ['Browse catalog', 'user-borrow-books.php', 'catalog'],
        ['My loans', 'user-return-books.php', 'loan'],
    ] as [$title, $url, $icon]) {
        $current = $url === 'user-dashboard.php' ? ' aria-current="page"' : '';
        echo '<a href="' . $url . '"' . $current . '>' . bk_dashboard_icon($icon) . '<span>' . $title . '</span></a>';
    }
    echo '<a class="desk-signout" href="logout.php">' . bk_dashboard_icon('logout') . '<span>Sign out</span></a></nav>';
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php $SITE_ICON_BASE = '../'; require dirname(__DIR__) . '/includes/site_head_icons.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My library · Bookking</title>
    <link rel="stylesheet" href="../assets/css/settings-modal.css">
    <link rel="stylesheet" href="../assets/css/dashboard-workspace.css?v=1">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
</head>
<body class="desk-body">
<a class="desk-skip" href="#member-home">Skip to content</a>
<div class="desk-frame">
    <aside class="desk-sidebar">
        <a href="user-dashboard.php" class="desk-brand"><?= bk_dashboard_icon('mark') ?><span>Bookking<small>Member library</small></span></a>
        <?php member_nav(); ?>
    </aside>
    <main id="member-home" class="desk-main">
        <header class="desk-top">
            <span class="desk-crumb"><span>Library</span><span aria-hidden="true">/</span><strong>Home</strong></span>
            <a class="desk-brand desk-mobile-brand" href="user-dashboard.php"><?= bk_dashboard_icon('mark') ?><span>Bookking</span></a>
            <button type="button" class="desk-account desk-account-button" onclick="openSettingsModal()" aria-label="Account settings">
                <?php if ($profilePicture && $profilePicture !== 'default.jpg'): ?>
                    <img class="profile-picture desk-avatar" src="../uploads/profile_pictures/<?= rawurlencode(basename($profilePicture)) ?>" alt="">
                <?php else: ?>
                    <?= bk_dashboard_icon('profile') ?>
                <?php endif; ?>
                <span><?= member_escape($userFullName) ?></span>
            </button>
            <details class="desk-mobile-menu">
                <summary aria-label="Library menu"><?= bk_dashboard_icon('menu') ?></summary>
                <?php member_nav(); ?>
            </details>
        </header>
        <div class="desk-wrap">
            <section class="desk-intro" aria-labelledby="member-title">
                <div><p class="desk-eyebrow">MEMBER LIBRARY</p><h1 id="member-title">Your library</h1><p>Find your next book or check what is due.</p></div>
                <a class="desk-primary" href="user-borrow-books.php"><?= bk_dashboard_icon('catalog') ?> Browse catalog</a>
            </section>
            <div class="desk-tiles desk-member-tiles" aria-label="My library totals">
                <?php foreach ($memberTiles as [$label, $value, $icon, $href]): ?>
                    <a class="desk-tile" href="<?= member_escape($href) ?>">
                        <span class="desk-tile-head"><span class="desk-icon"><?= bk_dashboard_icon($icon) ?></span><?= bk_dashboard_icon('arrow') ?></span>
                        <strong><?= number_format((int) $value) ?></strong>
                        <span><?= member_escape($label) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <section class="desk-panel" aria-labelledby="recommendations">
                <div class="desk-panel-head"><div><h2 id="recommendations">Recommended books</h2><p>Discover titles based on your reading and what is popular.</p></div></div>
                <?php if ($recommendedBooks): ?>
                    <div class="desk-book-grid">
                        <?php foreach ($recommendedBooks as $book): ?>
                            <?php $available = $book['availability'] === 'Available'; ?>
                            <a class="desk-book-card" href="book-details.php?id=<?= (int) $book['book_id'] ?>">
                                <?php if (!empty($book['cover_image_url'])): ?>
                                    <img class="desk-cover" src="<?= member_escape($book['cover_image_url']) ?>" alt="" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <span class="desk-cover desk-fallback-cover desk-cover-<?= (int) $book['book_id'] % 4 ?>" aria-hidden="true">
                                        <?= bk_dashboard_icon('book') ?><span><?= member_escape($book['title']) ?></span>
                                    </span>
                                <?php endif; ?>
                                <strong><?= member_escape($book['title']) ?></strong>
                                <small><?= member_escape($book['author']) ?></small>
                                <span class="desk-status<?= $available ? '' : ' desk-status-neutral' ?>"><?= $available ? 'Available' : 'On loan' ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="desk-empty"><?= $recommendationError ? 'Recommendations are temporarily unavailable.' : 'There are no books to recommend yet.' ?></p>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>
        <!-- Settings Modal -->
        <div id="settingsModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="settings-modal-title">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 id="settings-modal-title">Settings</h2>
                    <button type="button" class="close" onclick="closeSettingsModal()" aria-label="Close settings">×</button>
                </div>
                <div class="settings-form-container">
                    <!-- Profile Picture Section -->
                    <div class="profile-section">
                        <h3>Profile Picture</h3>
                        <div class="profile-picture-container" style="margin-bottom: 20px;">
                            <?php
                            $modalProfilePicture = isset($_SESSION['profile_picture']) && $_SESSION['profile_picture'] !== 'default.jpg' 
                                ? '../uploads/profile_pictures/' . $_SESSION['profile_picture'] 
                                : '../images/user.png';
                            ?>
                            <div class="profile-icon">
                                <img src="<?php echo htmlspecialchars($modalProfilePicture); ?>" alt="Profile Picture" class="profile-picture">
                            </div>
                            <div class="profile-picture-actions">
                                <input type="file" id="settings-profile-picture-input" accept="image/*" style="display: none;">
                                <label for="settings-profile-picture-input" class="action-btn change-btn">Change Picture</label>
                                <button type="button" onclick="removeProfilePicture()" class="action-btn remove-btn">Remove Picture</button>
                            </div>
                        </div>
                    </div>

                    <div style="border-top: 1px solid #eee; margin: 20px 0;"></div>

                    <!-- Password Change Section -->
                    <div class="password-section">
                        <h3>Change Password</h3>

                        <form id="settingsForm" onsubmit="return changePassword(event)">
                            <div class="form-group">
                                <label for="currentPassword">Current Password</label>
                                <div class="input-container">
                                    <input type="password" id="currentPassword" name="currentPassword" required>
                                    <i class="fa-regular fa-eye-slash toggle-password" onclick="togglePassword('currentPassword', this)"></i>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="newPassword">New Password</label>
                                <div class="input-container">
                                    <input type="password" id="newPassword" name="newPassword" required>
                                    <i class="fa-regular fa-eye-slash toggle-password" onclick="togglePassword('newPassword', this)"></i>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="confirmPassword">Confirm New Password</label>
                                <div class="input-container">
                                    <input type="password" id="confirmPassword" name="confirmPassword" required>
                                    <i class="fa-regular fa-eye-slash toggle-password" onclick="togglePassword('confirmPassword', this)"></i>
                                </div>
                            </div>

                            <div class="button-group">
                                <button type="button" class="cancel-btn" onclick="closeSettingsModal()">Cancel</button>
                                <button type="submit" class="confirm-btn">Update Password</button>
                            </div>
                        </form>
                    </div>

                    <div style="border-top: 1px solid #eee; margin: 20px 0;"></div>

                    <div class="danger-zone-section">
                        <h3>Danger Zone</h3>
                        <p class="danger-zone-copy">Deleting your account is permanent and cannot be undone.</p>
                        <button type="button" class="danger-btn" onclick="openDeleteAccountModal()">Delete Account</button>
                    </div>
                </div>
            </div>
        </div>

        <div id="deleteAccountModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title">
            <div class="modal-content delete-modal-content">
                <div class="modal-header">
                    <h2 id="delete-modal-title">Delete Account</h2>
                    <button type="button" class="close" onclick="closeDeleteAccountModal()" aria-label="Close delete confirmation">×</button>
                </div>
                <div class="settings-form-container">
                    <p class="delete-warning-text">Delete your account permanently? This cannot be undone.</p>
                    <div class="form-group">
                        <label for="deleteConfirmPassword">Current Password</label>
                        <div class="input-container">
                            <input type="password" id="deleteConfirmPassword" placeholder="Enter current password" required>
                            <i class="fa-regular fa-eye-slash toggle-password" onclick="togglePassword('deleteConfirmPassword', this)"></i>
                        </div>
                    </div>
                    <div class="button-group">
                        <button type="button" class="cancel-btn" onclick="closeDeleteAccountModal()">Cancel</button>
                        <button type="button" class="danger-btn" onclick="deleteAccount()">Delete Permanently</button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            // Add profile picture upload handler for settings modal
            document.addEventListener('DOMContentLoaded', function() {
                const settingsProfilePictureInput = document.getElementById('settings-profile-picture-input');
                if (settingsProfilePictureInput) {
                    settingsProfilePictureInput.addEventListener('change', function(e) {
                        const file = e.target.files[0];
                        if (file) {
                            const formData = new FormData();
                            formData.append('profilePicture', file);

                            fetch('update_user_settings.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => {
                                if (!response.ok) {
                                    throw new Error('Network response was not ok');
                                }
                                window.location.reload();
                            })
                            .catch(error => {
                                console.error('Error:', error);
                                alert('An error occurred while uploading the profile picture');
                            });
                        }
                    });
                }
            });

            function openSettingsModal() {
                const modal = document.getElementById('settingsModal');
                if (modal) {
                    modal.classList.add('show');
                    console.log('Modal opened'); // Debug log
                }
            }

            function closeSettingsModal() {
                const modal = document.getElementById('settingsModal');
                if (modal) {
                    modal.classList.remove('show');
                    console.log('Modal closed'); // Debug log
                }
            }

            // Add event listener for clicking outside the modal
            window.onclick = function(event) {
                const modal = document.getElementById('settingsModal');
                if (event.target == modal) {
                    closeSettingsModal();
                }
            }

            function togglePassword(inputId, icon) {
                const input = document.getElementById(inputId);
                if (input.type === 'password') {
                    input.type = 'text';
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                } else {
                    input.type = 'password';
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                }
            }

            function removeProfilePicture() {
                fetch('update_user_settings.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'remove_picture=1'
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        window.location.reload(); // Reload the page to show default picture
                    } else {
                        showNotification('Failed to remove profile picture', 'error');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showNotification('An error occurred while removing the profile picture', 'error');
                });
            }

            function showNotification(message, type = 'success') {
                const notification = document.getElementById('notification');
                const messageElement = document.getElementById('notification-message');
                const icon = notification.querySelector('i');
                
                // Remove existing classes
                notification.classList.remove('success', 'error');
                
                // Add appropriate class and icon
                if (type === 'success') {
                    notification.classList.add('success');
                    icon.className = 'fas fa-check-circle';
                } else {
                    notification.classList.add('error');
                    icon.className = 'fas fa-times-circle';
                }
                
                messageElement.textContent = message;
                notification.classList.add('show');
                
                setTimeout(() => {
                    notification.classList.remove('show');
                }, 3000);
            }

            function changePassword(event) {
                event.preventDefault();
                
                const currentPassword = document.getElementById('currentPassword').value;
                const newPassword = document.getElementById('newPassword').value;
                const confirmPassword = document.getElementById('confirmPassword').value;

                if (newPassword !== confirmPassword) {
                    showNotification('New passwords do not match!', 'error');
                    return false;
                }

                const formData = new FormData();
                formData.append('currentPassword', currentPassword);
                formData.append('newPassword', newPassword);

                fetch('update_user_settings.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showNotification('Password updated successfully!', 'success');
                        document.getElementById('settingsForm').reset();
                        closeSettingsModal();
                    } else {
                        showNotification(data.error || 'Failed to update password', 'error');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showNotification('An error occurred while updating the password', 'error');
                });

                return false;
            }

            function openDeleteAccountModal() {
                const modal = document.getElementById('deleteAccountModal');
                const passwordInput = document.getElementById('deleteConfirmPassword');
                if (passwordInput) {
                    passwordInput.value = '';
                }
                if (modal) {
                    modal.classList.add('show');
                }
            }

            function closeDeleteAccountModal() {
                const modal = document.getElementById('deleteAccountModal');
                if (modal) {
                    modal.classList.remove('show');
                }
            }

            async function deleteAccount() {
                const passwordInput = document.getElementById('deleteConfirmPassword');
                const password = passwordInput ? passwordInput.value : '';
                if (password.trim() === '') {
                    showNotification('Password is required to delete your account', 'error');
                    return;
                }

                try {
                    const formData = new FormData();
                    formData.append('delete_account', '1');
                    formData.append('currentPassword', password);

                    const response = await fetch('update_user_settings.php', {
                        method: 'POST',
                        body: formData,
                    });
                    const data = await response.json();

                    if (!data.success) {
                        showNotification(data.error || 'Failed to delete account', 'error');
                        return;
                    }

                    window.location.href = data.redirect || '../index.php';
                } catch (error) {
                    console.error('Error:', error);
                    showNotification('An error occurred while deleting account', 'error');
                }
            }
        </script>

    <!-- Add this notification div -->
    <div id="notification" class="notification">
        <div class="notification-content">
            <i class="fas fa-check-circle"></i>
            <span id="notification-message"></span>
        </div>
    </div>
</body>

</html>