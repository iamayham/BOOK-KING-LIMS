<?php
require_once dirname(__DIR__) . '/helpers/session_bootstrap.php';
bk_session_start();

// Check if user is logged in (accept numeric string from DB/session encode)
$uid = $_SESSION['user_id'] ?? null;
if ($uid === null || $uid === '' || (int) $uid <= 0) {
    error_log('User not logged in. Session data: ' . print_r($_SESSION, true));
    bk_finish_redirect(bk_absolute_url('index.php'));
}

// Debug: Log successful dashboard access
error_log("Dashboard accessed by user: " . $_SESSION['username']);

// Include database connection
$pdo = require '../database/db_connection.php';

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
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <?php $SITE_ICON_BASE = '../'; require dirname(__DIR__) . '/includes/site_head_icons.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>User Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/user-dashboard.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="../assets/css/user-dashboard-2.css?v=<?php echo time();?>">
    <link rel="stylesheet" href="../assets/css/settings-modal.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="../assets/css/user-shell-mobile.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="../assets/css/library-dashboard-polish.css?v=2">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <script>
        function updateTime() {
            const now = new Date();

            // Update time
            const timeString = now.toLocaleTimeString('en-US', {
                hour: 'numeric',
                minute: '2-digit',
                hour12: true
            });
            document.getElementById('current-time').textContent = timeString;

            // Update date
            const dateString = now.toLocaleDateString('en-US', {
                month: 'short',
                day: '2-digit',
                year: 'numeric'
            });
            document.getElementById('current-date').textContent = dateString;
        }

        // Update time every second
        setInterval(updateTime, 1000);

        // Initial call to display time immediately
        document.addEventListener('DOMContentLoaded', updateTime);
    </script>
</head>

<body class="user-app dashboard-page bk-member-dashboard">
<?php require_once __DIR__ . '/includes/user_shell_nav.php'; ?>

    <div class="main-content">
        <header class="header">
            <div class="header-brand-mobile" aria-hidden="true">
                <img src="../images/logo.png" alt="">
            </div>
            <div class="user-info">
                <div class="user-icon" onclick="openSettingsModal()" style="cursor: pointer;">
                    <?php
                    $profilePicturePath = $profilePicture !== 'default.jpg' 
                        ? '../uploads/profile_pictures/' . $profilePicture 
                        : '../images/user.png';
                    ?>
                    <img src="<?php echo htmlspecialchars($profilePicturePath); ?>" alt="User" class="profile-picture">
                </div>
                <div>
                    <div class="user-name"><?php echo htmlspecialchars($userFullName); ?></div>
                    <div class="user-role">User</div>
                </div>
            </div>
            <div class="time" aria-live="polite">
                <div id="current-time" class="current-time"></div>
                <div id="current-date" class="current-date"></div>
            </div>
            <button type="button" class="settings-icon" aria-label="Account settings" onclick="openSettingsModal()">
                <img src="../images/Vector.png" alt="">
            </button>
        </header>

        <section class="member-start" aria-labelledby="member-home-title">
            <div>
                <p class="member-kicker">BOOK KING LIBRARY</p>
                <h1 id="member-home-title">Your library</h1>
                <p>Find a book or see when your current loans are due.</p>
            </div>
            <form class="member-search" method="get" action="user-borrow-books.php" role="search">
                <label for="member-search-input">Search the catalog</label>
                <div class="member-search-row">
                    <input type="search" id="member-search-input" name="q" placeholder="Title, author, or category">
                    <button type="submit">Search</button>
                </div>
            </form>
        </section>

        <div class="dashboard-grid">
            <?php foreach ([
                ['Browse books', 'Find titles in the catalog.', $totalBooks, 'titles', 'user-borrow-books.php', 'browse.png'],
                ['Current loans', 'Check due dates and return a book.', (int) $totalBorrows - (int) $totalReturns, 'on loan', 'user-return-books.php?tab=borrowed', 'book-square 2.png'],
                ['Return history', 'See the books you’ve returned.', $totalReturns, 'returned', 'user-return-books.php?tab=returned', 'redo 1.png'],
            ] as [$title, $description, $count, $label, $href, $icon]): ?>
                <a href="<?= htmlspecialchars($href) ?>" class="card-link">
                    <div class="card">
                        <img src="../images/<?= htmlspecialchars($icon) ?>" alt="" class="member-card-icon">
                        <div class="card-content">
                            <h2><?= htmlspecialchars($title) ?></h2>
                            <p><?= htmlspecialchars($description) ?></p>
                            <span class="member-card-count"><?= number_format(max(0, (int) $count)) ?> <?= htmlspecialchars($label) ?></span>
                        </div>
                        <span class="member-card-arrow" aria-hidden="true">›</span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <section class="dashboard-recommendations popular-books-panel">
            <div class="member-recommendation-heading"><h2 class="dashboard-recommendations-title">Books you might like</h2><a href="user-borrow-books.php">View catalog <span aria-hidden="true">›</span></a></div>
            <div class="popular-books-grid" id="popular-books-container">
                <?php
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

                    // Show borrowable results first while retaining the original recommendation ranking within each group.
                    usort($recommendedBooks, static fn ($a, $b) =>
                        ($b['availability'] === 'Available') <=> ($a['availability'] === 'Available'));
                    foreach ($recommendedBooks as $index => $book) {
                        if ($index === 6) {
                            echo '</div><details class="member-more-books"><summary>More recommendations</summary><div class="popular-books-grid">';
                        }
                        $title = htmlspecialchars($book['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        $author = htmlspecialchars($book['author'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        $bookId = (int) $book['book_id'];
                        $available = $book['availability'] === 'Available';
                        $status = $available ? 'Available' : 'On loan';
                        $cover = !empty($book['cover_image_url'])
                            ? '<img class="member-cover" src="' . htmlspecialchars($book['cover_image_url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt="" loading="lazy">'
                            : '<span aria-hidden="true" class="member-cover member-cover-fallback member-cover-' . ($bookId % 4) . '"><span>' . $title . '</span><small>' . $author . '</small></span>';

                        echo '<a class="member-book" href="book-details.php?id=' . $bookId . '">' .
                            $cover . '<strong>' . $title . '</strong><span class="member-author">' . $author .
                            '</span><span class="member-status' . ($available ? ' is-available' : '') . '">' . $status . '</span></a>';
                    }
                    if (count($recommendedBooks) <= 6) {
                        if (!$recommendedBooks) echo '<p>No titles have been added yet.</p>';
                    }
                } catch (PDOException $e) {
                    echo '<p>Recommendations are temporarily unavailable.</p>';
                }
                ?>
            </div>
            <?php if (count($recommendedBooks ?? []) > 6): ?></details><?php endif; ?>
        </section>

        <script>
            function handleLogout() {
                window.location.href = 'logout.php';
            }
        </script>

        <!-- Settings Modal -->
        <div id="settingsModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2>Settings</h2>
                    <span class="close" onclick="closeSettingsModal()">×</span>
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

        <div id="deleteAccountModal" class="modal">
            <div class="modal-content delete-modal-content">
                <div class="modal-header">
                    <h2>Delete Account</h2>
                    <span class="close" onclick="closeDeleteAccountModal()">×</span>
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
    </div>

    <!-- Add this notification div -->
    <div id="notification" class="notification">
        <div class="notification-content">
            <i class="fas fa-check-circle"></i>
            <span id="notification-message"></span>
        </div>
    </div>
</body>

</html>