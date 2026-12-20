<?php

require_once __DIR__ . '/../../app/middleware/AuthMiddleware.php';

require_permission('dashboard.view');

$adminId = (int) ($_SESSION['admin']['id'] ?? 0);
$pageTitle = 'My Profile';

$pdo = db();
$baseUrl = rtrim(BASE_URL, '/');

$uploadDir = __DIR__ . '/../../uploads/admin-profiles/';

$errors = [];
$success = false;

if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        error_log('Unable to create profile upload directory.');
    }
}

/* -------------------------------------------------------
   FETCH ADMIN PROFILE
------------------------------------------------------- */

$stmt = $pdo->prepare("
    SELECT
        id,
        full_name,
        email,
        phone,
        profile_picture,
        role,
        status,
        last_login_at,
        created_at
    FROM admins
    WHERE id = :id
    LIMIT 1
");

$stmt->execute([':id' => $adminId]);

$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    exit('Admin account could not be found.');
}

/* -------------------------------------------------------
   PROCESS PROFILE UPDATE
------------------------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!function_exists('verify_csrf_token') || !verify_csrf_token($token)) {
        $errors[] = 'Your session security token is invalid. Please refresh the page and try again.';
    } else {

        $formAction = $_POST['form_action'] ?? 'update_profile';

        /* -------------------------------------------------------
           CHANGE PASSWORD
        ------------------------------------------------------- */

        if ($formAction === 'change_password') {

            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

            if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
                $errors[] = 'Please complete all password fields.';
            }

            if (empty($errors) && strlen($newPassword) < 8) {
                $errors[] = 'Your new password must contain at least 8 characters.';
            }

            if (
                empty($errors) &&
                (!preg_match('/[A-Z]/', $newPassword) ||
                 !preg_match('/[a-z]/', $newPassword) ||
                 !preg_match('/[0-9]/', $newPassword))
            ) {
                $errors[] = 'Use at least one uppercase letter, one lowercase letter and one number.';
            }

            if (empty($errors) && $newPassword !== $confirmPassword) {
                $errors[] = 'The new password and confirmation do not match.';
            }

            if (empty($errors)) {
                try {
                    $passwordStmt = $pdo->prepare("
                        SELECT password_hash
                        FROM admins
                        WHERE id = :id
                        LIMIT 1
                    ");
                    $passwordStmt->execute([':id' => $adminId]);
                    $passwordRecord = $passwordStmt->fetch(PDO::FETCH_ASSOC);

                    if (
                        !$passwordRecord ||
                        !password_verify($currentPassword, $passwordRecord['password_hash'])
                    ) {
                        $errors[] = 'Your current password is incorrect.';
                    } elseif (password_verify($newPassword, $passwordRecord['password_hash'])) {
                        $errors[] = 'Your new password must be different from your current password.';
                    } else {
                        $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);

                        $updatePassword = $pdo->prepare("
                            UPDATE admins
                            SET
                                password_hash = :password_hash,
                                updated_at = CURRENT_TIMESTAMP
                            WHERE id = :id
                            LIMIT 1
                        ");

                        $updatePassword->execute([
                            ':password_hash' => $newPasswordHash,
                            ':id' => $adminId
                        ]);

                        session_regenerate_id(true);

                        header('Location: ' . $baseUrl . '/admin/profile/?password_changed=1');
                        exit;
                    }

                } catch (Throwable $e) {
                    error_log('Password update failed: ' . $e->getMessage());
                    $errors[] = 'Unable to update your password. Please try again.';
                }
            }

        /* -------------------------------------------------------
           UPDATE PERSONAL PROFILE
        ------------------------------------------------------- */

        } elseif ($formAction === 'update_profile') {

    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    $removePicture = isset($_POST['remove_profile_picture']);

    $newPicture = $profile['profile_picture'];
    $uploadedNewPicture = false;
    $newFilePath = null;
    $fileName = null;

    /* Validate full name */
    if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 200) {
        $errors[] = 'Please enter a valid full name.';
    }

    /* Validate email */
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $errors[] = 'Please enter a valid email address.';
    }

    /* Validate phone */
    if ($phone !== '' && !preg_match('/^[0-9+\s().-]{7,25}$/', $phone)) {
        $errors[] = 'Please enter a valid phone number.';
    }

    /* Prevent duplicate email */
    if (empty($errors)) {

        $checkEmail = $pdo->prepare("
            SELECT id
            FROM admins
            WHERE email = :email
              AND id != :id
            LIMIT 1
        ");

        $checkEmail->execute([
            ':email' => $email,
            ':id' => $adminId
        ]);

        if ($checkEmail->fetch(PDO::FETCH_ASSOC)) {
            $errors[] = 'This email address is already used by another account.';
        }
    }

    /* Handle picture upload */
    $hasUpload = isset($_FILES['profile_picture'])
        && ($_FILES['profile_picture']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($hasUpload) {

        if ($_FILES['profile_picture']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Profile picture upload failed. Please try again.';

        } elseif ($_FILES['profile_picture']['size'] > 3 * 1024 * 1024) {
            $errors[] = 'Profile picture must not exceed 3MB.';

        } else {

            $imageInfo = @getimagesize($_FILES['profile_picture']['tmp_name']);

            if (!$imageInfo) {
                $errors[] = 'Please upload a valid image.';

            } else {

                $allowedTypes = [
                    IMAGETYPE_JPEG => 'jpg',
                    IMAGETYPE_PNG => 'png',
                    IMAGETYPE_WEBP => 'webp'
                ];

                $imageType = $imageInfo[2];

                if (!isset($allowedTypes[$imageType])) {
                    $errors[] = 'Only JPG, PNG and WEBP images are allowed.';
                }
            }
        }

        if (empty($errors)) {

            if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
                $errors[] = 'The profile picture upload directory is not writable.';

            } else {

                try {

                    $extension = $allowedTypes[$imageType];

                    $fileName = 'admin_' . $adminId . '_' . bin2hex(random_bytes(12)) . '.' . $extension;

                    $newFilePath = $uploadDir . $fileName;

                    if (move_uploaded_file(
                        $_FILES['profile_picture']['tmp_name'],
                        $newFilePath
                    )) {
                        $newPicture = 'uploads/admin-profiles/' . $fileName;
                        $uploadedNewPicture = true;

                    } else {
                        $errors[] = 'Unable to save the uploaded profile picture.';
                    }

                } catch (Throwable $e) {

                    error_log('Profile picture upload failed: ' . $e->getMessage());

                    $errors[] = 'Unable to process the profile picture. Please try again.';
                }
            }
        }

    } elseif ($removePicture) {

        $newPicture = null;
    }

    /* Save profile details */
    if (empty($errors)) {

        try {

            $update = $pdo->prepare("
                UPDATE admins
                SET
                    full_name = :full_name,
                    email = :email,
                    phone = :phone,
                    profile_picture = :profile_picture,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
                LIMIT 1
            ");

            $update->execute([
                ':full_name' => $fullName,
                ':email' => $email,
                ':phone' => $phone !== '' ? $phone : null,
                ':profile_picture' => $newPicture,
                ':id' => $adminId
            ]);

            /* Remove old picture only after successful update */
            if (
                ($uploadedNewPicture || $removePicture) &&
                !empty($profile['profile_picture'])
            ) {

                $oldRelativePath = ltrim($profile['profile_picture'], '/');

                $oldPicturePath = realpath(
                    __DIR__ . '/../../' . $oldRelativePath
                );

                $safeUploadDirectory = realpath($uploadDir);

                if (
                    $oldPicturePath &&
                    $safeUploadDirectory &&
                    strpos(
                        $oldPicturePath,
                        $safeUploadDirectory . DIRECTORY_SEPARATOR
                    ) === 0 &&
                    is_file($oldPicturePath)
                ) {
                    @unlink($oldPicturePath);
                }
            }

            /* Refresh session data for topbar */
            $_SESSION['admin']['full_name'] = $fullName;
            $_SESSION['admin']['email'] = $email;
            $_SESSION['admin']['phone'] = $phone;
            $_SESSION['admin']['profile_picture'] = $newPicture;

            header('Location: ' . $baseUrl . '/admin/profile/?updated=1');
            exit;

        } catch (Throwable $e) {

            if (
                $uploadedNewPicture &&
                $newFilePath &&
                is_file($newFilePath)
            ) {
                @unlink($newFilePath);
            }

            error_log('Profile update failed: ' . $e->getMessage());

            $errors[] = 'Unable to update your profile. Please try again.';
        }
    }

        }

    }
}

/* -------------------------------------------------------
   DISPLAY DATA
------------------------------------------------------- */

$success = (
    (isset($_GET['updated']) && $_GET['updated'] === '1') ||
    (isset($_GET['password_changed']) && $_GET['password_changed'] === '1')
);

$successTitle = (isset($_GET['password_changed']) && $_GET['password_changed'] === '1')
    ? 'Password Updated!'
    : 'Changes Saved!';

$successMessage = (isset($_GET['password_changed']) && $_GET['password_changed'] === '1')
    ? 'Your account password has been changed successfully.'
    : 'Your profile has been updated successfully.';

$pictureUrl = '';

if (!empty($profile['profile_picture'])) {
    $pictureUrl = $baseUrl . '/' . ltrim($profile['profile_picture'], '/');
}

$initials = '';

foreach (preg_split('/\s+/', trim($profile['full_name'])) as $part) {
    if ($part !== '') {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
}

$initials = mb_substr($initials, 0, 2);

$roleLabels = [
    'super_admin' => 'Super Admin',
    'finance' => 'Finance',
    'registrar' => 'Registrar',
    'content_manager' => 'Content Manager'
];

$roleLabel = $roleLabels[$profile['role']]
    ?? ucfirst(str_replace('_', ' ', $profile['role']));

$statusLabel = ucfirst(str_replace('_', ' ', $profile['status']));

require_once __DIR__ . '/../includes/header.php';

?>

<style>
/* ==========================================================================
   PRIME DIPLOMATS — MY PROFILE
   Premium corporate interface — scoped to .profile-page
   ========================================================================== */

.profile-page {
    --pf-surface:         #FFFFFF;
    --pf-surface-tint:    #F5F9FF;
    --pf-border:          #E3EAF4;
    --pf-border-strong:   #C9DBF3;
    --pf-border-hairline: #EEF2F8;

    --pf-heading:         #142B52;
    --pf-text:            #44546B;
    --pf-muted:           #7C8CA4;
    --pf-faint:           #A0AEC0;

    --pf-blue:            #1769C2;
    --pf-blue-deep:       #123B73;
    --pf-blue-soft:       #EAF2FF;
    --pf-blue-glow:       rgba(23, 105, 194, 0.07);

    --pf-green:           #159B72;
    --pf-green-soft:      #E6F7F0;
    --pf-green-deep:      #0F7A59;

    --pf-orange:          #EF941D;
    --pf-orange-soft:     #FFF3DF;
    --pf-orange-deep:     #B4690A;

    --pf-red:             #E94B61;
    --pf-red-soft:        #FFF0F2;
    --pf-red-deep:        #C62F46;

    --pf-shadow-1:
        0 1px 2px rgba(20, 43, 82, .04),
        0 2px 6px rgba(20, 43, 82, .04);
    --pf-shadow-2:
        0 2px 4px rgba(20, 43, 82, .05),
        0 8px 20px rgba(20, 43, 82, .08),
        0 16px 40px rgba(20, 43, 82, .06);
    --pf-shadow-lift:
        0 2px 4px rgba(20, 43, 82, .05),
        0 12px 28px rgba(20, 43, 82, .10),
        0 26px 52px rgba(20, 43, 82, .08);

    --pf-radius:          14px;
    --pf-radius-sm:       10px;

    --pf-ease:            cubic-bezier(.2, .7, .2, 1);
    --pf-ease-out:        cubic-bezier(.22, 1, .36, 1);

    width: 100%;
    max-width: 1360px;
    margin: 0 auto;
    padding: 28px 0 56px;
    color: var(--pf-text);
    animation: pfPageEnter 520ms var(--pf-ease) both;
}

.profile-page *,
.profile-page *::before,
.profile-page *::after {
    box-sizing: border-box;
}

.profile-page i {
    font-size: inherit;
    line-height: 1;
}

@keyframes pfPageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes pfFadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}

@keyframes pfStatusPulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(21, 155, 114, .4); }
    50%      { box-shadow: 0 0 0 6px rgba(21, 155, 114, 0); }
}


/* ---------- Page heading ---------- */

.profile-page .profile-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    margin: 0 0 22px;
    padding: 0 0 20px;
    border-bottom: 1px solid var(--pf-border);
    animation: pfFadeUp 560ms 40ms var(--pf-ease) both;
}

.profile-page .profile-heading h1 {
    margin: 0;
    color: var(--pf-heading);
    font: 700 26px/1.2 'Inter', system-ui, sans-serif;
    letter-spacing: -0.6px;
}

.profile-page .profile-heading p {
    margin: 8px 0 0;
    max-width: 620px;
    color: var(--pf-muted);
    font: 400 13px/1.7 'Inter', system-ui, sans-serif;
}

.profile-page .profile-heading-label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 13px;
    border: 1px solid var(--pf-border-strong);
    border-radius: 20px;
    background: var(--pf-blue-soft);
    color: var(--pf-blue-deep);
    font: 700 11px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    white-space: nowrap;
    box-shadow: 0 1px 2px rgba(20, 43, 82, .04);
}

.profile-page .profile-heading-label i {
    font-size: 15px;
}


/* ---------- Alerts ---------- */

.profile-page .profile-alert {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 18px;
    margin-bottom: 20px;
    border-radius: var(--pf-radius-sm);
    font: 500 12.5px/1.55 'Inter', system-ui, sans-serif;
    animation: pfFadeUp 520ms var(--pf-ease) both;
}

.profile-page .profile-alert.error {
    border: 1px solid #F5D5D5;
    background: var(--pf-red-soft);
    color: #A52A2A;
}

.profile-page .profile-alert-icon {
    font-size: 17px;
    flex-shrink: 0;
}

.profile-page .profile-alert strong {
    display: block;
    margin-bottom: 2px;
    font-weight: 700;
}

.profile-page .profile-alert ul {
    margin: 5px 0 0;
    padding-left: 18px;
}


/* ---------- Layout ---------- */

.profile-page .profile-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 20px;
    align-items: start;
}

.profile-page .profile-card,
.profile-page .profile-form-card {
    min-width: 0;
    border: 1px solid var(--pf-border);
    border-radius: var(--pf-radius);
    background: var(--pf-surface);
    box-shadow: var(--pf-shadow-1);
    transition:
        box-shadow 360ms var(--pf-ease-out),
        border-color 360ms var(--pf-ease-out),
        transform 360ms var(--pf-ease-out);
}

.profile-page .profile-card:hover,
.profile-page .profile-form-card:hover {
    border-color: var(--pf-border-strong);
    box-shadow: var(--pf-shadow-2);
}

.profile-page .profile-card {
    display: grid;
    grid-template-columns: 270px minmax(0, 1fr);
    align-items: center;
    gap: 26px;
    padding: 22px 26px;
    animation: pfFadeUp 600ms 100ms var(--pf-ease) both;
    background:
        radial-gradient(120% 90% at 100% 0%, var(--pf-blue-glow) 0%, transparent 55%),
        var(--pf-surface);
}

.profile-page .profile-content-column {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    align-items: stretch;
    min-width: 0;
}

.profile-page .profile-form-card {
    padding: 24px 24px 22px;
    animation: pfFadeUp 600ms var(--pf-ease) both;
}

.profile-page .profile-content-column > .profile-form-card:nth-child(1) {
    animation-delay: 160ms;
}

.profile-page .profile-content-column > .profile-form-card:nth-child(2) {
    animation-delay: 220ms;
}


/* ---------- Overview (left side of profile card) ---------- */

.profile-page .profile-overview {
    display: grid;
    grid-template-columns: 76px minmax(0, 1fr);
    column-gap: 15px;
    align-items: center;
    min-width: 0;
    text-align: left;
}

.profile-page .profile-photo-wrap {
    grid-column: 1;
    grid-row: 1 / 4;
    position: relative;
    width: 76px;
    margin: 0;
}

.profile-page .profile-photo {
    width: 76px;
    height: 76px;
    border-radius: 50%;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(145deg, var(--pf-blue-soft), #DCEBFC);
    border: 3px solid #FFFFFF;
    box-shadow:
        0 0 0 1px var(--pf-border-strong),
        0 6px 18px rgba(23, 105, 194, .12);
    color: var(--pf-blue);
    font: 800 24px/1 'Inter', system-ui, sans-serif;
    letter-spacing: -1px;
    transition: transform 360ms var(--pf-ease-out), box-shadow 360ms var(--pf-ease-out);
}

.profile-page .profile-photo:hover {
    transform: scale(1.04);
    box-shadow:
        0 0 0 3px var(--pf-blue-soft),
        0 10px 24px rgba(23, 105, 194, .18);
}

.profile-page .profile-photo img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.profile-page .profile-photo-status {
    position: absolute;
    right: 1px;
    bottom: 3px;
    width: 17px;
    height: 17px;
    border: 3px solid #FFFFFF;
    border-radius: 50%;
    background: var(--pf-green);
    animation: pfStatusPulse 2.4s var(--pf-ease) infinite;
}

.profile-page .profile-overview h2 {
    grid-column: 2;
    align-self: end;
    margin: 0 0 3px;
    color: var(--pf-heading);
    font: 700 17px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.3px;
    overflow-wrap: anywhere;
}

.profile-page .profile-overview > p {
    grid-column: 2;
    align-self: center;
    margin: 0;
    color: var(--pf-muted);
    font: 500 12px/1.5 'Inter', system-ui, sans-serif;
    overflow-wrap: anywhere;
}

.profile-page .profile-role {
    grid-column: 2;
    justify-self: start;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 6px;
    padding: 5px 10px;
    border: 1px solid var(--pf-border-strong);
    border-radius: 20px;
    background: var(--pf-blue-soft);
    color: var(--pf-blue-deep);
    font: 700 10.5px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
}

.profile-page .profile-role i {
    font-size: 13px;
}

/* Account details (right side of profile card) */

.profile-page .profile-details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 24px;
    align-items: center;
    min-width: 0;
    padding: 0 0 0 26px;
    margin: 0;
    border-left: 1px solid var(--pf-border-hairline);
}

.profile-page .profile-details-heading {
    grid-column: 1 / -1;
    margin: 0 0 8px;
    color: var(--pf-muted);
    font: 700 10px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.5px;
    text-transform: uppercase;
}

.profile-page .profile-detail {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--pf-border-hairline);
    font-size: 11.5px;
}

.profile-page .profile-detail:nth-last-child(-n+2) {
    border-bottom: 0;
}

.profile-page .profile-detail-label {
    color: var(--pf-muted);
    font: 700 10px/1.4 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    white-space: nowrap;
}

.profile-page .profile-detail-value {
    color: var(--pf-heading);
    font: 600 12px/1.4 'Inter', system-ui, sans-serif;
    text-align: right;
    overflow-wrap: anywhere;
}

.profile-page .profile-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--pf-green-deep);
}

.profile-page .profile-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--pf-green);
}


/* ---------- Form card header ---------- */

.profile-page .profile-form-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding-bottom: 16px;
    margin-bottom: 20px;
    border-bottom: 1px solid var(--pf-border-hairline);
}

.profile-page .profile-form-header h2 {
    margin: 0;
    color: var(--pf-heading);
    font: 700 17px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.3px;
}

.profile-page .profile-form-header p {
    margin: 5px 0 0;
    color: var(--pf-muted);
    font: 400 12px/1.55 'Inter', system-ui, sans-serif;
}

.profile-page .profile-edit-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 10px;
    border: 1px solid var(--pf-border-strong);
    border-radius: 7px;
    background: var(--pf-blue-soft);
    color: var(--pf-blue-deep);
    font: 700 10px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    white-space: nowrap;
}

.profile-page .profile-edit-label i {
    font-size: 13px;
}


/* ---------- Form fields ---------- */

.profile-page .profile-form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    column-gap: 14px;
    row-gap: 0;
}

.profile-page .profile-field {
    min-width: 0;
    margin-bottom: 18px;
}

.profile-page .profile-field.full {
    grid-column: 1 / -1;
}

.profile-page .profile-field label {
    display: block;
    margin-bottom: 7px;
    color: var(--pf-heading);
    font: 700 11px/1 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.2px;
}

.profile-page .profile-field input[type="text"],
.profile-page .profile-field input[type="email"],
.profile-page .profile-field input[type="tel"],
.profile-page .profile-field input[type="password"] {
    display: block;
    width: 100%;
    height: 44px;
    padding: 0 13px;
    border: 1px solid var(--pf-border);
    border-radius: var(--pf-radius-sm);
    background: #FFFFFF;
    color: var(--pf-heading);
    font: 500 13px/1.45 'Inter', system-ui, sans-serif;
    outline: none;
    transition:
        border-color 200ms var(--pf-ease),
        box-shadow 200ms var(--pf-ease),
        background-color 200ms var(--pf-ease);
}

.profile-page .profile-field input:focus {
    border-color: var(--pf-blue);
    background: #FCFDFF;
    box-shadow: 0 0 0 3px rgba(23, 105, 194, .12);
}

.profile-page .profile-field input::placeholder {
    color: var(--pf-faint);
}

.profile-page .profile-field input[type="file"] {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
}


/* ---------- Image upload ---------- */

.profile-page .profile-upload-area {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 14px;
    border: 1px dashed var(--pf-border-strong);
    border-radius: var(--pf-radius-sm);
    background: var(--pf-surface-tint);
    transition:
        border-color 200ms var(--pf-ease),
        background-color 200ms var(--pf-ease);
}

.profile-page .profile-upload-area:hover {
    border-color: var(--pf-blue);
    background: #F0F6FF;
}

.profile-page .profile-upload-preview {
    grid-column: 1;
    grid-row: 1 / 4;
    width: 72px;
    height: 72px;
    border-radius: 50%;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(145deg, var(--pf-blue-soft), #DCEBFC);
    border: 3px solid #FFFFFF;
    box-shadow:
        0 0 0 1px var(--pf-border-strong),
        0 6px 16px rgba(23, 105, 194, .12);
    color: var(--pf-blue);
    font: 800 22px/1 'Inter', system-ui, sans-serif;
    transition: transform 320ms var(--pf-ease-out), box-shadow 320ms var(--pf-ease-out);
}

.profile-page .profile-upload-area:hover .profile-upload-preview {
    transform: scale(1.04);
    box-shadow:
        0 0 0 3px var(--pf-blue-soft),
        0 10px 22px rgba(23, 105, 194, .18);
}

.profile-page .profile-upload-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.profile-page .profile-upload-content {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.profile-page .profile-upload-content strong {
    margin: 0;
    color: var(--pf-heading);
    font: 700 13px/1.3 'Inter', system-ui, sans-serif;
}

.profile-page .profile-upload-content p {
    margin: 0;
    color: var(--pf-muted);
    font: 500 11.5px/1.45 'Inter', system-ui, sans-serif;
}

.profile-page .profile-upload-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 6px;
}

.profile-page .profile-upload-help {
    display: block;
    margin: 2px 0 0;
    color: var(--pf-faint);
    font: 500 10.5px/1.4 'Inter', system-ui, sans-serif;
}

.profile-page .profile-upload-button,
.profile-page .profile-remove-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    min-height: 32px;
    padding: 0 11px;
    border-radius: 8px;
    font: 700 11px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    transition:
        background-color 220ms var(--pf-ease-out),
        border-color 220ms var(--pf-ease-out),
        color 220ms var(--pf-ease-out),
        transform 220ms var(--pf-ease-out);
}

.profile-page .profile-upload-button {
    border: 1px solid var(--pf-border-strong);
    background: var(--pf-blue-soft);
    color: var(--pf-blue-deep);
}

.profile-page .profile-upload-button:hover {
    background: var(--pf-blue);
    border-color: var(--pf-blue);
    color: #FFFFFF;
    transform: translateY(-1px);
}

.profile-page .profile-remove-button {
    border: 1px solid #F5D5D5;
    background: var(--pf-red-soft);
    color: var(--pf-red-deep);
}

.profile-page .profile-remove-button:hover {
    background: var(--pf-red);
    border-color: var(--pf-red);
    color: #FFFFFF;
    transform: translateY(-1px);
}

.profile-page .profile-remove-button[hidden] {
    display: none;
}

.profile-page .profile-upload-help {
    grid-column: 2;
    grid-row: 4;
    align-self: start;
    display: block;
    margin: 4px 0 0;
    color: var(--pf-faint);
    font: 500 10.5px/1.4 'Inter', system-ui, sans-serif;
}

.profile-page .profile-remove-confirm {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 10px;
    color: var(--pf-red-deep);
    font: 500 11px/1.4 'Inter', system-ui, sans-serif;
    cursor: pointer;
}

.profile-page .profile-remove-confirm input {
    width: 14px;
    height: 14px;
    accent-color: var(--pf-red);
}


/* ---------- Save actions ---------- */

.profile-page .profile-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 4px;
    padding-top: 16px;
    border-top: 1px solid var(--pf-border-hairline);
}

.profile-page .profile-save-note {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex: 1;
    color: var(--pf-muted);
    font: 500 11px/1.5 'Inter', system-ui, sans-serif;
}

.profile-page .profile-save-note i {
    font-size: 14px;
    color: var(--pf-blue);
    flex-shrink: 0;
}

.profile-page .profile-save {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    flex-shrink: 0;
    min-height: 40px;
    padding: 0 16px;
    border: 1px solid var(--pf-blue);
    border-radius: var(--pf-radius-sm);
    background: var(--pf-blue);
    color: #FFFFFF;
    font: 700 11.5px/1 'Inter', system-ui, sans-serif;
    white-space: nowrap;
    cursor: pointer;
    box-shadow: 0 3px 8px rgba(23, 105, 194, .14);
    transition:
        background-color 420ms var(--pf-ease-out),
        border-color 420ms var(--pf-ease-out),
        transform 420ms var(--pf-ease-out),
        box-shadow 420ms var(--pf-ease-out);
}

.profile-page .profile-save:hover {
    background: var(--pf-blue-deep);
    border-color: var(--pf-blue-deep);
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(23, 105, 194, .18);
}

.profile-page .profile-save:active {
    transform: translateY(0);
    box-shadow: none;
}

.profile-page .profile-save:disabled {
    opacity: .75;
    cursor: wait;
    transform: none;
}

.profile-page .profile-save .save-spinner {
    display: none;
    width: 14px;
    height: 14px;
    border: 2px solid rgba(255, 255, 255, .45);
    border-top-color: #FFFFFF;
    border-radius: 50%;
    animation: pfSpin .7s linear infinite;
}

.profile-page .profile-save.is-loading .save-spinner {
    display: inline-block;
}

.profile-page .profile-save.is-loading .save-icon {
    display: none;
}

@keyframes pfSpin {
    to { transform: rotate(360deg); }
}


/* ---------- Security card ---------- */

.profile-page .profile-security-card {
    animation-delay: 220ms;
}

.profile-page .security-intro {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 13px 14px;
    margin-bottom: 18px;
    border: 1px solid var(--pf-border-hairline);
    border-radius: var(--pf-radius-sm);
    background: var(--pf-surface-tint);
}

.profile-page .security-intro-icon {
    width: 34px;
    height: 34px;
    min-width: 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    background: var(--pf-blue-soft);
    color: var(--pf-blue);
    font-size: 17px;
}

.profile-page .security-intro strong {
    display: block;
    margin: 1px 0 3px;
    color: var(--pf-heading);
    font: 700 12px/1.3 'Inter', system-ui, sans-serif;
}

.profile-page .security-intro p {
    margin: 0;
    color: var(--pf-muted);
    font: 400 11px/1.55 'Inter', system-ui, sans-serif;
}

.profile-page .password-input-wrap {
    position: relative;
}

.profile-page .password-input-wrap input {
    padding-right: 42px !important;
}

.profile-page .password-toggle {
    position: absolute;
    top: 50%;
    right: 9px;
    transform: translateY(-50%);
    width: 28px;
    height: 28px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--pf-muted);
    font-size: 17px;
    cursor: pointer;
    transition: color 200ms var(--pf-ease), background-color 200ms var(--pf-ease);
}

.profile-page .password-toggle:hover {
    color: var(--pf-blue);
    background: var(--pf-blue-soft);
}

.profile-page .password-strength {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: 8px;
}

.profile-page .password-strength-track {
    height: 5px;
    flex: 1;
    overflow: hidden;
    border-radius: 10px;
    background: var(--pf-border-hairline);
}

.profile-page .password-strength-track span {
    display: block;
    width: 0;
    height: 100%;
    border-radius: inherit;
    background: var(--pf-red);
    transition: width 250ms var(--pf-ease), background-color 250ms var(--pf-ease);
}

.profile-page .password-strength > span {
    min-width: 88px;
    color: var(--pf-faint);
    font: 500 10px/1.3 'Inter', system-ui, sans-serif;
    text-align: right;
}

.profile-page .password-requirements {
    padding: 12px 14px;
    margin: 2px 0 16px;
    border: 1px solid var(--pf-border-hairline);
    border-radius: var(--pf-radius-sm);
    background: var(--pf-surface-tint);
}

.profile-page .password-requirements > strong {
    display: block;
    margin-bottom: 8px;
    color: var(--pf-heading);
    font: 700 11px/1.3 'Manrope', 'Inter', sans-serif;
    letter-spacing: 0.2px;
}

.profile-page .password-requirements ul {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 7px 14px;
    padding: 0;
    margin: 0;
    list-style: none;
}

.profile-page .password-requirements li {
    display: flex;
    align-items: center;
    gap: 7px;
    color: var(--pf-faint);
    font: 500 10.5px/1.4 'Inter', system-ui, sans-serif;
    transition: color 200ms var(--pf-ease);
}

.profile-page .password-requirements li i {
    color: var(--pf-faint);
    font-size: 13px;
    transition: color 200ms var(--pf-ease);
}

.profile-page .password-requirements li.is-valid {
    color: var(--pf-green-deep);
}

.profile-page .password-requirements li.is-valid i {
    color: var(--pf-green);
}

.profile-page .password-match-hint {
    display: block;
    min-height: 14px;
    margin-top: 6px;
    color: var(--pf-faint);
    font: 500 10px/1.4 'Inter', system-ui, sans-serif;
}

.profile-page .password-match-hint.is-match {
    color: var(--pf-green-deep);
}

.profile-page .password-match-hint.is-mismatch {
    color: var(--pf-red-deep);
}


/* ==========================================================================
   PREMIUM SUCCESS MODAL
   ========================================================================== */

.profile-page .profile-success-overlay {
    position: fixed;
    inset: 0;
    z-index: 99999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(20, 43, 82, .48);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    opacity: 0;
    visibility: hidden;
    transition: opacity 280ms var(--pf-ease-out), visibility 280ms var(--pf-ease-out);
    pointer-events: none;
}

.profile-page .profile-success-overlay.is-visible {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}

.profile-page .profile-success-modal {
    width: 100%;
    max-width: 400px;
    padding: 32px 28px 26px;
    border: 1px solid var(--pf-border);
    border-radius: 18px;
    background: var(--pf-surface);
    text-align: center;
    box-shadow:
        0 8px 24px rgba(20, 43, 82, .14),
        0 32px 64px rgba(20, 43, 82, .16);
    opacity: 0;
    transform: translateY(18px) scale(0.96);
    transition:
        opacity 320ms var(--pf-ease-out),
        transform 380ms cubic-bezier(.22, 1, .36, 1);
}

.profile-page .profile-success-overlay.is-visible .profile-success-modal {
    opacity: 1;
    transform: translateY(0) scale(1);
}

.profile-page .profile-success-icon {
    position: relative;
    width: 76px;
    height: 76px;
    margin: 0 auto 20px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.profile-page .profile-success-loader {
    position: absolute;
    inset: 0;
    border: 3px solid var(--pf-border-hairline);
    border-top-color: var(--pf-blue);
    border-right-color: var(--pf-blue);
    border-radius: 50%;
    animation: pfSuccessSpin 850ms linear infinite;
}

@keyframes pfSuccessSpin {
    to { transform: rotate(360deg); }
}

.profile-page .profile-success-check {
    width: 64px;
    height: 64px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: var(--pf-green-soft);
    color: var(--pf-green-deep);
    font-size: 32px;
    opacity: 0;
    transform: scale(0.5);
}

.profile-page .profile-success-overlay.is-complete .profile-success-loader {
    display: none;
}

.profile-page .profile-success-overlay.is-complete .profile-success-check {
    animation: pfCheckEnter 550ms cubic-bezier(.2, .9, .3, 1.3) forwards;
}

@keyframes pfCheckEnter {
    0% { opacity: 0; transform: scale(0.4); }
    65% { opacity: 1; transform: scale(1.13); }
    100% { opacity: 1; transform: scale(1); }
}

.profile-page .profile-success-title {
    margin: 0 0 9px;
    color: var(--pf-heading);
    font: 700 20px/1.3 'Inter', system-ui, sans-serif;
    letter-spacing: -0.3px;
    opacity: 0;
    transform: translateY(7px);
    transition: opacity 320ms var(--pf-ease-out), transform 320ms var(--pf-ease-out);
}

.profile-page .profile-success-message {
    margin: 0;
    color: var(--pf-muted);
    font: 400 13px/1.65 'Inter', system-ui, sans-serif;
    opacity: 0;
    transform: translateY(7px);
    transition: opacity 320ms var(--pf-ease-out) 60ms, transform 320ms var(--pf-ease-out) 60ms;
}

.profile-page .profile-success-overlay.is-complete .profile-success-title,
.profile-page .profile-success-overlay.is-complete .profile-success-message {
    opacity: 1;
    transform: translateY(0);
}

.profile-page .profile-success-button {
    width: 100%;
    height: 44px;
    margin-top: 24px;
    border: 1px solid var(--pf-blue);
    border-radius: var(--pf-radius-sm);
    background: var(--pf-blue);
    color: #FFFFFF;
    font: 700 12.5px/1 'Inter', system-ui, sans-serif;
    cursor: pointer;
    opacity: 0;
    transform: translateY(7px);
    transition:
        opacity 320ms var(--pf-ease-out) 120ms,
        transform 320ms var(--pf-ease-out) 120ms,
        background-color 220ms var(--pf-ease-out),
        border-color 220ms var(--pf-ease-out);
}

.profile-page .profile-success-overlay.is-complete .profile-success-button {
    opacity: 1;
    transform: translateY(0);
}

.profile-page .profile-success-button:hover {
    background: var(--pf-blue-deep);
    border-color: var(--pf-blue-deep);
}


/* ---------- Responsive ---------- */

@media (max-width: 1050px) {
    .profile-page .profile-card {
        grid-template-columns: 235px minmax(0, 1fr);
        gap: 18px;
        padding: 20px 22px;
    }

    .profile-page .profile-details {
        padding-left: 18px;
        column-gap: 15px;
    }

    .profile-page .profile-content-column {
        gap: 16px;
    }

    .profile-page .profile-form-card {
        padding: 22px 20px;
    }
}

@media (max-width: 850px) {
    .profile-page .profile-content-column {
        grid-template-columns: minmax(0, 1fr);
    }

    .profile-page .profile-card {
        grid-template-columns: 220px minmax(0, 1fr);
    }
}

@media (max-width: 700px) {
    .profile-page {
        padding: 18px 0 40px;
    }

    .profile-page .profile-heading {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }

    .profile-page .profile-heading h1 {
        font-size: 22px;
    }

    .profile-page .profile-heading-label {
        display: none;
    }

    .profile-page .profile-card {
        grid-template-columns: minmax(0, 1fr);
        gap: 17px;
        padding: 18px;
    }

    .profile-page .profile-overview {
        grid-template-columns: 68px minmax(0, 1fr);
    }

    .profile-page .profile-photo-wrap,
    .profile-page .profile-photo {
        width: 68px;
        height: 68px;
    }

    .profile-page .profile-photo {
        font-size: 22px;
    }

    .profile-page .profile-details {
        padding: 14px 0 0;
        border-left: 0;
        border-top: 1px solid var(--pf-border-hairline);
        column-gap: 14px;
    }

    .profile-page .profile-form-card {
        padding: 20px 17px;
    }

    .profile-page .profile-form-header {
        gap: 8px;
    }

    .profile-page .profile-edit-label {
        display: none;
    }

    .profile-page .profile-upload-area {
        align-items: flex-start;
        padding: 12px;
        gap: 12px;
    }

    .profile-page .profile-upload-preview {
        width: 52px;
        height: 52px;
        min-width: 52px;
    }

    .profile-page .profile-actions {
        flex-direction: column;
        align-items: stretch;
    }

    .profile-page .profile-save {
        width: 100%;
    }

    .profile-page .password-requirements ul {
        grid-template-columns: 1fr;
    }

    .profile-page .profile-success-modal {
        padding: 28px 22px 22px;
    }
}

@media (max-width: 480px) {
    .profile-page .profile-details {
        grid-template-columns: minmax(0, 1fr);
    }

    .profile-page .profile-details-heading {
        grid-column: 1;
    }

    .profile-page .profile-detail,
    .profile-page .profile-detail:nth-last-child(-n+2) {
        border-bottom: 1px solid var(--pf-border-hairline);
    }

    .profile-page .profile-detail:last-child {
        border-bottom: 0;
    }

    .profile-page .profile-form-grid {
        grid-template-columns: 1fr;
    }

    .profile-page .profile-field.full {
        grid-column: auto;
    }
}

@media (prefers-reduced-motion: reduce) {
    .profile-page *,
    .profile-page *::before,
    .profile-page *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>


<div class="profile-page">

    <div class="profile-heading">
        <div>
            <h1>My Profile</h1>
            <p>Manage your personal information and administrator account.</p>
        </div>

        <div class="profile-heading-label">
            <i class="bx bx-user-circle" aria-hidden="true"></i>
            Personal Account
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="profile-alert error" role="alert">
            <i class="bx bx-error-circle profile-alert-icon" aria-hidden="true"></i>
            <div>
                <strong>Please review the following:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <div class="profile-layout">

        <!-- ACCOUNT OVERVIEW -->
        <section class="profile-card">

            <div class="profile-overview">

                <div class="profile-photo-wrap">
                    <div class="profile-photo">

                        <?php if ($pictureUrl): ?>
                            <img
                                src="<?= htmlspecialchars($pictureUrl) ?>"
                                alt="Profile picture"
                            >
                        <?php else: ?>
                            <?= htmlspecialchars($initials) ?>
                        <?php endif; ?>

                    </div>

                    <span class="profile-photo-status"
                          title="Account active"></span>
                </div>

                <h2><?= htmlspecialchars($profile['full_name']) ?></h2>

                <p><?= htmlspecialchars($profile['email']) ?></p>

                <span class="profile-role">
                    <i class="bx bx-shield-quarter" aria-hidden="true"></i>
                    <?= htmlspecialchars($roleLabel) ?>
                </span>

            </div>

            <div class="profile-details">

                <h3 class="profile-details-heading">Account Information</h3>

                <div class="profile-detail">
                    <span class="profile-detail-label">Account Status</span>
                    <span class="profile-detail-value profile-status">
                        <?= htmlspecialchars($statusLabel) ?>
                    </span>
                </div>

                <div class="profile-detail">
                    <span class="profile-detail-label">Phone Number</span>
                    <span class="profile-detail-value">
                        <?= htmlspecialchars($profile['phone'] ?: 'Not provided') ?>
                    </span>
                </div>

                <div class="profile-detail">
                    <span class="profile-detail-label">Last Login</span>
                    <span class="profile-detail-value">
                        <?= !empty($profile['last_login_at'])
                            ? htmlspecialchars(date('d M Y, H:i', strtotime($profile['last_login_at'])))
                            : 'Not available' ?>
                    </span>
                </div>

                <div class="profile-detail">
                    <span class="profile-detail-label">Member Since</span>
                    <span class="profile-detail-value">
                        <?= htmlspecialchars(date('d M Y', strtotime($profile['created_at']))) ?>
                    </span>
                </div>

            </div>

        </section>

        <!-- PROFILE CONTENT COLUMN -->
        <div class="profile-content-column">

        <!-- PERSONAL INFORMATION -->
        <section class="profile-form-card">

            <div class="profile-form-header">
                <div>
                    <h2>Personal Information</h2>
                    <p>Keep your account details accurate and up to date.</p>
                </div>

                <span class="profile-edit-label">
                    <i class="bx bx-edit-alt" aria-hidden="true"></i>
                    Edit Details
                </span>
            </div>

            <form
                method="POST"
                enctype="multipart/form-data"
                id="profileForm"
            >

                <input type="hidden" name="form_action" value="update_profile">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(csrf_token()) ?>"
                >

                <div class="profile-form-grid">

                    <div class="profile-field full">
                        <label for="full_name">Full Name</label>

                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            value="<?= htmlspecialchars($profile['full_name']) ?>"
                            placeholder="Enter your full name"
                            required
                            minlength="2"
                            maxlength="200"
                            autocomplete="name"
                        >
                    </div>

                    <div class="profile-field">
                        <label for="email">Email Address</label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="<?= htmlspecialchars($profile['email']) ?>"
                            placeholder="name@example.com"
                            required
                            maxlength="190"
                            autocomplete="email"
                        >
                    </div>

                    <div class="profile-field">
                        <label for="phone">Phone Number</label>

                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            value="<?= htmlspecialchars($profile['phone'] ?? '') ?>"
                            placeholder="+255 7XX XXX XXX"
                            maxlength="25"
                            autocomplete="tel"
                        >
                    </div>

                    <div class="profile-field full">

                        <label>Profile Picture</label>

                        <div class="profile-upload-area">

                            <div class="profile-upload-preview" id="uploadPreview">

                                <?php if ($pictureUrl): ?>
                                    <img
                                        id="previewImage"
                                        src="<?= htmlspecialchars($pictureUrl) ?>"
                                        alt="Selected profile picture"
                                    >
                                    <span id="previewInitials" hidden>
                                        <?= htmlspecialchars($initials) ?>
                                    </span>
                                <?php else: ?>
                                    <span id="previewInitials">
                                        <?= htmlspecialchars($initials) ?>
                                    </span>
                                    <img id="previewImage" src="" alt="" hidden>
                                <?php endif; ?>

                            </div>

                            <div class="profile-upload-content">

                                <strong id="uploadTitle">
                                    <?= $pictureUrl
                                        ? 'Update your profile photo'
                                        : 'Add a profile photo' ?>
                                </strong>

                                <p id="uploadDescription">
                                    Choose a clear photo to help identify your account.
                                </p>

                                <div class="profile-upload-actions">

                                    <label
                                        for="profile_picture"
                                        class="profile-upload-button"
                                    >
                                        <i class="bx bx-camera" aria-hidden="true"></i>
                                        Choose Photo
                                    </label>

                                    <button
                                        type="button"
                                        class="profile-remove-button"
                                        id="removePhotoButton"
                                        <?= $pictureUrl ? '' : 'hidden' ?>
                                    >
                                        <i class="bx bx-trash" aria-hidden="true"></i>
                                        Remove
                                    </button>

                                </div>

                                <span class="profile-upload-help">
                                    JPG, PNG or WEBP · Maximum 3MB
                                </span>

                            </div>

                        </div>

                        <input
                            type="file"
                            id="profile_picture"
                            name="profile_picture"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >

                        <label class="profile-remove-confirm" id="removeConfirm" hidden>
                            <input
                                type="checkbox"
                                name="remove_profile_picture"
                                id="remove_profile_picture"
                                value="1"
                            >
                            Remove my current profile picture when saving
                        </label>

                    </div>

                </div>

                <div class="profile-actions">

                    <span class="profile-save-note">
                        <i class="bx bx-lock-alt" aria-hidden="true"></i>
                        Your account information is securely updated.
                    </span>

                    <button
                        type="submit"
                        class="profile-save"
                        id="profileSaveButton"
                    >
                        <i class="bx bx-save save-icon" aria-hidden="true"></i>
                        <span class="save-spinner"></span>
                        <span id="saveButtonText">Save Changes</span>
                    </button>

                </div>

            </form>

        </section>

        <!-- ACCOUNT SECURITY / CHANGE PASSWORD -->
        <section class="profile-form-card profile-security-card">

            <div class="profile-form-header">
                <div>
                    <h2>Account Security</h2>
                    <p>Keep your administrator account protected with a strong password.</p>
                </div>

                <span class="profile-edit-label">
                    <i class="bx bx-shield-quarter" aria-hidden="true"></i>
                    Secure Access
                </span>
            </div>

            <div class="security-intro">
                <span class="security-intro-icon"><i class="bx bx-lock-alt" aria-hidden="true"></i></span>
                <div>
                    <strong>Change your password</strong>
                    <p>For your protection, enter your current password before choosing a new one.</p>
                </div>
            </div>

            <form method="POST" id="passwordForm" autocomplete="off">

                <input type="hidden" name="form_action" value="change_password">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(csrf_token()) ?>"
                >

                <div class="profile-form-grid security-form-grid">

                    <div class="profile-field full password-field">
                        <label for="current_password">Current Password</label>
                        <div class="password-input-wrap">
                            <input
                                type="password"
                                id="current_password"
                                name="current_password"
                                placeholder="Enter your current password"
                                autocomplete="current-password"
                                required
                            >
                            <button type="button" class="password-toggle" data-target="current_password" aria-label="Show current password">
                                <i class="bx bx-show" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <div class="profile-field password-field">
                        <label for="new_password">New Password</label>
                        <div class="password-input-wrap">
                            <input
                                type="password"
                                id="new_password"
                                name="new_password"
                                placeholder="Create a new password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="password-toggle" data-target="new_password" aria-label="Show new password">
                                <i class="bx bx-show" aria-hidden="true"></i>
                            </button>
                        </div>

                        <div class="password-strength" id="passwordStrength" aria-live="polite">
                            <div class="password-strength-track">
                                <span id="passwordStrengthBar"></span>
                            </div>
                            <span id="passwordStrengthText">Password strength</span>
                        </div>
                    </div>

                    <div class="profile-field password-field">
                        <label for="confirm_password">Confirm New Password</label>
                        <div class="password-input-wrap">
                            <input
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                placeholder="Re-enter your new password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="password-toggle" data-target="confirm_password" aria-label="Show password confirmation">
                                <i class="bx bx-show" aria-hidden="true"></i>
                            </button>
                        </div>
                        <span class="password-match-hint" id="passwordMatchHint"></span>
                    </div>

                </div>

                <div class="password-requirements">
                    <strong>Password requirements</strong>
                    <ul>
                        <li id="reqLength"><i class="bx bx-check-circle" aria-hidden="true"></i> At least 8 characters</li>
                        <li id="reqUpper"><i class="bx bx-check-circle" aria-hidden="true"></i> At least one uppercase letter</li>
                        <li id="reqLower"><i class="bx bx-check-circle" aria-hidden="true"></i> At least one lowercase letter</li>
                        <li id="reqNumber"><i class="bx bx-check-circle" aria-hidden="true"></i> At least one number</li>
                    </ul>
                </div>

                <div class="profile-actions">
                    <span class="profile-save-note">
                        <i class="bx bx-shield-quarter" aria-hidden="true"></i>
                        Your password is stored securely using password hashing.
                    </span>

                    <button type="submit" class="profile-save" id="passwordSaveButton">
                        <i class="bx bx-lock-alt save-icon" aria-hidden="true"></i>
                        <span class="save-spinner"></span>
                        <span id="passwordSaveButtonText">Update Password</span>
                    </button>
                </div>

            </form>

        </section>

        </div>

    </div>

</div>


<!-- PREMIUM SUCCESS MODAL -->
<div class="profile-page" style="padding: 0; margin: 0; max-width: none;">
    <div
        class="profile-success-overlay"
        id="profileSuccessOverlay"
        role="dialog"
        aria-modal="true"
        aria-labelledby="profileSuccessTitle"
        aria-describedby="profileSuccessMessage"
        <?= $success ? '' : 'aria-hidden="true"' ?>
    >
        <div class="profile-success-modal">

            <div class="profile-success-icon">

                <div class="profile-success-loader"></div>

                <div class="profile-success-check">
                    <i class="bx bx-check" aria-hidden="true"></i>
                </div>

            </div>

            <h2 class="profile-success-title" id="profileSuccessTitle">
                <?= htmlspecialchars($successTitle) ?>
            </h2>

            <p class="profile-success-message" id="profileSuccessMessage">
                <?= htmlspecialchars($successMessage) ?>
            </p>

            <button
                type="button"
                class="profile-success-button"
                id="profileSuccessContinue"
            >
                Continue
            </button>

        </div>
    </div>
</div>


<script>

/* =====================================================
   PRIME DIPLOMATS - PROFILE INTERACTIONS
===================================================== */

document.addEventListener('DOMContentLoaded', function () {

    try {
        const savedTheme = localStorage.getItem('pd.admin.theme') || 'light';
        document.documentElement.setAttribute('data-admin-theme', savedTheme);
        document.body.setAttribute('data-admin-theme', savedTheme);
        document.body.classList.toggle('pd-theme-dark', savedTheme === 'dark');
    } catch (error) {
        document.body.classList.remove('pd-theme-dark');
    }

    const form = document.getElementById('profileForm');

    const fileInput = document.getElementById('profile_picture');
    const previewImage = document.getElementById('previewImage');
    const previewInitials = document.getElementById('previewInitials');

    const removeButton = document.getElementById('removePhotoButton');
    const removeConfirm = document.getElementById('removeConfirm');
    const removeCheckbox = document.getElementById('remove_profile_picture');

    const uploadTitle = document.getElementById('uploadTitle');
    const uploadDescription = document.getElementById('uploadDescription');

    const saveButton = document.getElementById('profileSaveButton');
    const saveButtonText = document.getElementById('saveButtonText');

    const successOverlay = document.getElementById('profileSuccessOverlay');
    const successContinue = document.getElementById('profileSuccessContinue');

    let originalPicture = previewImage && previewImage.getAttribute('src')
        ? previewImage.getAttribute('src')
        : '';

    let previewObjectUrl = null;
    let successCloseTimer = null;

    /* -------------------------------------------------
       IMAGE PREVIEW
    ------------------------------------------------- */

    function revokePreviewUrl() {

        if (previewObjectUrl) {
            URL.revokeObjectURL(previewObjectUrl);
            previewObjectUrl = null;
        }
    }

    function showOriginalPicture() {

        revokePreviewUrl();

        if (originalPicture) {

            previewImage.src = originalPicture;
            previewImage.hidden = false;

            if (previewInitials) {
                previewInitials.hidden = true;
            }

        } else {

            previewImage.hidden = true;

            if (previewInitials) {
                previewInitials.hidden = false;
            }
        }
    }

    fileInput.addEventListener('change', function () {

        const file = this.files && this.files[0];

        if (!file) {
            showOriginalPicture();
            return;
        }

        const allowedTypes = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        if (!allowedTypes.includes(file.type)) {

            alert('Please select a JPG, PNG or WEBP image.');

            this.value = '';

            showOriginalPicture();

            return;
        }

        if (file.size > 3 * 1024 * 1024) {

            alert('The selected image must not exceed 3MB.');

            this.value = '';

            showOriginalPicture();

            return;
        }

        revokePreviewUrl();

        previewObjectUrl = URL.createObjectURL(file);

        previewImage.src = previewObjectUrl;
        previewImage.hidden = false;

        if (previewInitials) {
            previewInitials.hidden = true;
        }

        removeCheckbox.checked = false;
        removeConfirm.hidden = true;

        removeButton.hidden = false;

        uploadTitle.textContent = 'New profile photo selected';
        uploadDescription.textContent = file.name;
    });

    /* -------------------------------------------------
       REMOVE PROFILE PHOTO
    ------------------------------------------------- */

    removeButton.addEventListener('click', function () {

        fileInput.value = '';

        revokePreviewUrl();

        previewImage.hidden = true;

        if (previewInitials) {
            previewInitials.hidden = false;
        }

        removeConfirm.hidden = false;
        removeCheckbox.checked = true;

        removeButton.hidden = true;

        uploadTitle.textContent = 'Profile photo will be removed';
        uploadDescription.textContent = 'Save your changes to confirm removal.';
    });

    removeCheckbox.addEventListener('change', function () {

        if (this.checked) {

            fileInput.value = '';

            revokePreviewUrl();

            previewImage.hidden = true;

            if (previewInitials) {
                previewInitials.hidden = false;
            }

            removeButton.hidden = true;

            uploadTitle.textContent = 'Profile photo will be removed';
            uploadDescription.textContent = 'Save your changes to confirm removal.';

        } else {

            showOriginalPicture();

            removeButton.hidden = !originalPicture;

            uploadTitle.textContent = originalPicture
                ? 'Update your profile photo'
                : 'Add a profile photo';

            uploadDescription.textContent =
                'Choose a clear photo to help identify your account.';
        }
    });

    fileInput.addEventListener('click', function () {

        if (removeCheckbox.checked) {

            removeCheckbox.checked = false;

            removeConfirm.hidden = true;
        }
    });

    /* -------------------------------------------------
       FORM LOADING STATE
    ------------------------------------------------- */

    form.addEventListener('submit', function (event) {

        if (!form.checkValidity()) {
            return;
        }

        saveButton.disabled = true;

        saveButton.classList.add('is-loading');

        saveButtonText.textContent = 'Saving Changes...';
    });

    /* -------------------------------------------------
       PASSWORD VISIBILITY, STRENGTH AND CONFIRMATION
    ------------------------------------------------- */

    document.querySelectorAll('.password-toggle').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            const target = document.getElementById(this.dataset.target);
            const icon = this.querySelector('i');

            if (!target || !icon) return;

            const showPassword = target.type === 'password';
            target.type = showPassword ? 'text' : 'password';
            icon.className = showPassword ? 'bx bx-hide' : 'bx bx-show';
            this.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
        });
    });

    const newPasswordInput = document.getElementById('new_password');
    const confirmPasswordInput = document.getElementById('confirm_password');
    const strengthBar = document.getElementById('passwordStrengthBar');
    const strengthText = document.getElementById('passwordStrengthText');
    const passwordMatchHint = document.getElementById('passwordMatchHint');

    function setRequirement(id, valid) {
        const item = document.getElementById(id);
        if (item) item.classList.toggle('is-valid', valid);
    }

    function updatePasswordFeedback() {
        if (!newPasswordInput) return;

        const value = newPasswordInput.value;
        const checks = {
            length: value.length >= 8,
            upper: /[A-Z]/.test(value),
            lower: /[a-z]/.test(value),
            number: /[0-9]/.test(value)
        };

        setRequirement('reqLength', checks.length);
        setRequirement('reqUpper', checks.upper);
        setRequirement('reqLower', checks.lower);
        setRequirement('reqNumber', checks.number);

        const score = Object.values(checks).filter(Boolean).length;

        if (strengthBar && strengthText) {
            const widths = ['0%', '25%', '50%', '75%', '100%'];
            const labels = ['Password strength', 'Weak', 'Fair', 'Good', 'Strong'];

            strengthBar.style.width = widths[score];
            strengthText.textContent = labels[score];
            strengthBar.style.background = score <= 1
                ? '#D92D20'
                : score === 2
                    ? '#F79009'
                    : score === 3
                        ? '#2E90FA'
                        : '#12A66A';
        }

        if (confirmPasswordInput && passwordMatchHint) {
            if (!confirmPasswordInput.value) {
                passwordMatchHint.textContent = '';
                passwordMatchHint.className = 'password-match-hint';
            } else if (value === confirmPasswordInput.value) {
                passwordMatchHint.textContent = 'Passwords match';
                passwordMatchHint.className = 'password-match-hint is-match';
            } else {
                passwordMatchHint.textContent = 'Passwords do not match';
                passwordMatchHint.className = 'password-match-hint is-mismatch';
            }
        }
    }

    if (newPasswordInput) {
        newPasswordInput.addEventListener('input', updatePasswordFeedback);
    }

    if (confirmPasswordInput) {
        confirmPasswordInput.addEventListener('input', updatePasswordFeedback);
    }

    const passwordForm = document.getElementById('passwordForm');
    const passwordSaveButton = document.getElementById('passwordSaveButton');
    const passwordSaveButtonText = document.getElementById('passwordSaveButtonText');

    if (passwordForm) {
        passwordForm.addEventListener('submit', function (event) {
            if (!passwordForm.checkValidity()) return;

            const newValue = newPasswordInput.value;
            const confirmValue = confirmPasswordInput.value;

            if (newValue !== confirmValue) {
                event.preventDefault();
                passwordMatchHint.textContent = 'Passwords do not match';
                passwordMatchHint.className = 'password-match-hint is-mismatch';
                confirmPasswordInput.focus();
                return;
            }

            if (
                newValue.length < 8 ||
                !/[A-Z]/.test(newValue) ||
                !/[a-z]/.test(newValue) ||
                !/[0-9]/.test(newValue)
            ) {
                event.preventDefault();
                newPasswordInput.focus();
                return;
            }

            passwordSaveButton.disabled = true;
            passwordSaveButton.classList.add('is-loading');
            passwordSaveButtonText.textContent = 'Updating Password...';
        });
    }

    /* -------------------------------------------------
       PREMIUM SUCCESS MODAL
    ------------------------------------------------- */

    function closeSuccessModal() {

        if (successCloseTimer) {
            clearTimeout(successCloseTimer);
            successCloseTimer = null;
        }

        successOverlay.classList.remove('is-visible');
        successOverlay.classList.remove('is-complete');

        successOverlay.setAttribute('aria-hidden', 'true');

        document.body.style.overflow = '';

        const currentUrl = new URL(window.location.href);

        if (currentUrl.searchParams.has('updated')) {

            currentUrl.searchParams.delete('updated');

            window.history.replaceState({}, '', currentUrl.toString());
        }
    }

    function showSuccessModal() {

        successOverlay.setAttribute('aria-hidden', 'false');

        successOverlay.classList.add('is-visible');

        document.body.style.overflow = 'hidden';

        /* Allow loading animation to appear first */
        window.setTimeout(function () {

            successOverlay.classList.add('is-complete');

        }, 1050);

        /* Automatically close after completion */
        successCloseTimer = window.setTimeout(function () {

            closeSuccessModal();

        }, 4800);
    }

    successContinue.addEventListener('click', function () {
        closeSuccessModal();
    });

    successOverlay.addEventListener('click', function (event) {

        if (event.target === successOverlay) {
            closeSuccessModal();
        }
    });

    document.addEventListener('keydown', function (event) {

        if (
            event.key === 'Escape' &&
            successOverlay.classList.contains('is-visible')
        ) {
            closeSuccessModal();
        }
    });

    <?php if ($success): ?>
        showSuccessModal();
    <?php endif; ?>

});

</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>