<?php
declare(strict_types=1);

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('utrechts_archief_cms');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$configPath = __DIR__ . DIRECTORY_SEPARATOR . 'cms_config.local.php';
if (!is_file($configPath)) {
    http_response_code(503);
    ?>
    <!DOCTYPE html>
    <html lang="nl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>CMS instellen | Het Utrechts Archief</title>
        <link rel="stylesheet" href="style.css">
    </head>
    <body class="cms-page">
        <main class="cms-shell">
            <section class="cms-card">
                <h1>CMS instellen</h1>
                <p>Kopieer <code>cms_config.example.php</code> naar
                    <code>cms_config.local.php</code> en vul daar je CMS-gebruikersnaam
                    en wachtwoordhash in. Het lokale configuratiebestand wordt niet
                    opgenomen in Git.</p>
                <p>Genereer een hash met PHP en gebruik een sterk, uniek wachtwoord.</p>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

$cmsConfig = require $configPath;
if (
    !is_array($cmsConfig) ||
    !isset($cmsConfig['username'], $cmsConfig['password_hash']) ||
    !is_string($cmsConfig['username']) ||
    !is_string($cmsConfig['password_hash']) ||
    $cmsConfig['username'] === '' ||
    $cmsConfig['password_hash'] === '' ||
    $cmsConfig['password_hash'] === 'REPLACE_WITH_A_PASSWORD_HASH'
) {
    http_response_code(503);
    exit('CMS configuration is invalid.');
}

if (!isset($_SESSION['cms_csrf_token'])) {
    $_SESSION['cms_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = (string) $_SESSION['cms_csrf_token'];
$errorMessage = '';
$noticeMessage = isset($_GET['saved']) ? 'Wijzigingen opgeslagen.' : '';
$formValues = [];
$timestampId = filter_var(
    $_POST['timestamp_id'] ?? $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$timestampId = $timestampId === false ? null : $timestampId;

$verifyCsrf = static function () use ($csrfToken): bool {
    return isset($_POST['csrf_token']) &&
        is_string($_POST['csrf_token']) &&
        hash_equals($csrfToken, $_POST['csrf_token']);
};

$authenticated = !empty($_SESSION['cms_authenticated']);
$action = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (string) ($_POST['action'] ?? '')
    : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$verifyCsrf()) {
        $errorMessage = 'De sessie is verlopen. Vernieuw de pagina en probeer opnieuw.';
    } elseif ($action === 'login') {
        $submittedUsername = (string) ($_POST['username'] ?? '');
        $submittedPassword = (string) ($_POST['password'] ?? '');
        if (
            hash_equals($cmsConfig['username'], $submittedUsername) &&
            password_verify($submittedPassword, $cmsConfig['password_hash'])
        ) {
            session_regenerate_id(true);
            $_SESSION['cms_authenticated'] = true;
            $_SESSION['cms_csrf_token'] = bin2hex(random_bytes(32));
            header('Location: cms.php');
            exit;
        }
        $errorMessage = 'Gebruikersnaam of wachtwoord is onjuist.';
    } elseif (!$authenticated) {
        http_response_code(403);
        $errorMessage = 'Log in om deze actie uit te voeren.';
    } elseif ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        session_destroy();
        header('Location: cms.php');
        exit;
    } else {
        $formValues = $_POST;
        require_once __DIR__ . '/connection.php';

        if (!isset($conn) || !$conn instanceof PDO) {
            http_response_code(503);
            $errorMessage = 'De database is niet beschikbaar.';
        } elseif ($timestampId === null) {
            $errorMessage = 'Selecteer eerst een geldig tijdstip.';
        } else {
            try {
                $existsStatement = $conn->prepare(
                    'SELECT id FROM video_timestamps WHERE id = ?'
                );
                $existsStatement->execute([$timestampId]);
                if ($existsStatement->fetchColumn() === false) {
                    throw new InvalidArgumentException('Dit tijdstip bestaat niet meer.');
                }

                if ($action === 'save_timestamp') {
                    $title = trim((string) ($_POST['title'] ?? ''));
                    $information = trim((string) ($_POST['information'] ?? ''));
                    $videoTime = filter_var(
                        $_POST['video_time_seconds'] ?? '',
                        FILTER_VALIDATE_FLOAT
                    );

                    if ($title === '' || strlen($title) > 255) {
                        throw new InvalidArgumentException('Vul een titel in van maximaal 255 tekens.');
                    }
                    if (
                        $videoTime === false ||
                        !is_finite((float) $videoTime) ||
                        $videoTime < 0 ||
                        $videoTime > 9999999.999
                    ) {
                        throw new InvalidArgumentException('Vul een geldige, positieve videotijd in seconden in.');
                    }

                    $parseCoordinate = static function (
                        string $field,
                        float $minimum,
                        float $maximum
                    ): ?float {
                        $value = trim((string) ($_POST[$field] ?? ''));
                        if ($value === '') {
                            return null;
                        }
                        $coordinate = filter_var($value, FILTER_VALIDATE_FLOAT);
                        if (
                            $coordinate === false ||
                            !is_finite((float) $coordinate) ||
                            $coordinate < $minimum ||
                            $coordinate > $maximum
                        ) {
                            throw new InvalidArgumentException('Controleer de latitude en longitude.');
                        }
                        return (float) $coordinate;
                    };

                    $latitude = $parseCoordinate('latitude', -90, 90);
                    $longitude = $parseCoordinate('longitude', -180, 180);
                    $statement = $conn->prepare(
                        'UPDATE video_timestamps
                        SET video_time_seconds = ?, title = ?, `information` = ?,
                            latitude = ?, longitude = ?
                        WHERE id = ?'
                    );
                    $statement->execute([
                        $videoTime,
                        $title,
                        $information,
                        $latitude,
                        $longitude,
                        $timestampId,
                    ]);
                } elseif ($action === 'upload_information_images') {
                    $caption = trim((string) ($_POST['caption'] ?? ''));
                    cmsUploadImages(
                        $conn,
                        $timestampId,
                        'video_timestamp_information_images',
                        'information_images',
                        $caption
                    );
                } elseif ($action === 'upload_tab_images') {
                    $caption = trim((string) ($_POST['caption'] ?? ''));
                    cmsUploadImages(
                        $conn,
                        $timestampId,
                        'video_timestamp_content',
                        'tab_images',
                        $caption
                    );
                } elseif ($action === 'delete_image') {
                    $imageId = filter_var(
                        $_POST['image_id'] ?? null,
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1]]
                    );
                    $kind = (string) ($_POST['image_kind'] ?? '');
                    $tables = [
                        'information' => 'video_timestamp_information_images',
                        'tab' => 'video_timestamp_content',
                    ];
                    if ($imageId === false || !isset($tables[$kind])) {
                        throw new InvalidArgumentException('Selecteer een geldige afbeelding.');
                    }
                    $statement = $conn->prepare(
                        'DELETE FROM ' . $tables[$kind] . ' WHERE id = ? AND timestamp_id = ?'
                    );
                    $statement->execute([$imageId, $timestampId]);
                } else {
                    throw new InvalidArgumentException('Onbekende CMS-actie.');
                }

                header('Location: cms.php?id=' . $timestampId . '&saved=1');
                exit;
            } catch (InvalidArgumentException $e) {
                $errorMessage = $e->getMessage();
            } catch (Throwable $e) {
                error_log('CMS action failed: ' . $e->getMessage());
                $errorMessage = 'Opslaan is niet gelukt. Controleer de database en probeer opnieuw.';
            }
        }
    }
}

function cmsUploadImages(
    PDO $conn,
    int $timestampId,
    string $tableName,
    string $inputName,
    string $caption
): void {
    if (strlen($caption) > 255) {
        throw new InvalidArgumentException('Een bijschrift mag maximaal 255 tekens bevatten.');
    }

    $files = $_FILES[$inputName] ?? null;
    if (!is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
        throw new InvalidArgumentException('Selecteer minimaal één afbeelding.');
    }
    if (count($files['name']) > 10) {
        throw new InvalidArgumentException('Upload maximaal 10 afbeeldingen per keer.');
    }

    $uploads = [];
    foreach ($files['name'] as $index => $name) {
        $error = $files['error'][$index] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Een afbeelding kon niet worden ontvangen. Probeer het opnieuw.');
        }
        $uploads[] = [
            'tmp_name' => $files['tmp_name'][$index] ?? '',
            'size' => (int) ($files['size'][$index] ?? 0),
        ];
    }
    if (count($uploads) === 0) {
        throw new InvalidArgumentException('Selecteer minimaal één afbeelding.');
    }

    $uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'assets' .
        DIRECTORY_SEPARATOR . 'cms-uploads';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('De uploadmap kon niet worden aangemaakt.');
    }

    $mimeExtensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $movedFiles = [];
    $conn->beginTransaction();

    try {
        $sortStatement = $conn->prepare(
            'SELECT COALESCE(MAX(sort_order) + 1, 0)
            FROM ' . $tableName . '
            WHERE timestamp_id = ?'
        );
        $sortStatement->execute([$timestampId]);
        $sortOrder = (int) $sortStatement->fetchColumn();
        $insertStatement = $conn->prepare(
            'INSERT INTO ' . $tableName . ' (timestamp_id, image_path, caption, sort_order)
            VALUES (?, ?, ?, ?)'
        );
        $fileInfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($uploads as $upload) {
            if ($upload['size'] <= 0 || $upload['size'] > 8 * 1024 * 1024) {
                throw new InvalidArgumentException('Elke afbeelding moet kleiner zijn dan 8 MB.');
            }
            $temporaryPath = $upload['tmp_name'];
            $mimeType = $fileInfo->file($temporaryPath);
            if (!isset($mimeExtensions[$mimeType]) || getimagesize($temporaryPath) === false) {
                throw new InvalidArgumentException('Gebruik alleen geldige JPG-, PNG- of WebP-afbeeldingen.');
            }

            $filename = 'timestamp-' . bin2hex(random_bytes(16)) . '.' . $mimeExtensions[$mimeType];
            $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
            if (!move_uploaded_file($temporaryPath, $destination)) {
                throw new RuntimeException('Een afbeelding kon niet in de uploadmap worden opgeslagen.');
            }
            $movedFiles[] = $destination;

            $insertStatement->execute([
                $timestampId,
                'assets/cms-uploads/' . $filename,
                $caption !== '' ? $caption : null,
                $sortOrder,
            ]);
            $sortOrder++;
        }

        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        foreach ($movedFiles as $movedFile) {
            if (is_file($movedFile)) {
                unlink($movedFile);
            }
        }
        throw $e;
    }
}

function cmsLoadImages(PDO $conn, int $timestampId, string $tableName): array
{
    $statement = $conn->prepare(
        'SELECT id, image_path, caption
        FROM ' . $tableName . '
        WHERE timestamp_id = ?
        ORDER BY sort_order ASC, id ASC'
    );
    $statement->execute([$timestampId]);
    $assetsRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'assets');
    $images = [];

    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $image) {
        $resolvedPath = realpath(
            __DIR__ . DIRECTORY_SEPARATOR .
            str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $image['image_path'])
        );
        if (
            $assetsRoot === false ||
            $resolvedPath === false ||
            strncasecmp(
                $resolvedPath,
                $assetsRoot . DIRECTORY_SEPARATOR,
                strlen($assetsRoot . DIRECTORY_SEPARATOR)
            ) !== 0
        ) {
            error_log('Ignored CMS image with an invalid or missing assets path.');
            continue;
        }

        $image['public_path'] = 'assets/' . str_replace(
            DIRECTORY_SEPARATOR,
            '/',
            substr($resolvedPath, strlen($assetsRoot) + 1)
        );
        $images[] = $image;
    }
    return $images;
}

if (!$authenticated) {
    ?>
    <!DOCTYPE html>
    <html lang="nl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Inloggen | CMS Het Utrechts Archief</title>
        <link rel="stylesheet" href="style.css">
    </head>
    <body class="cms-page">
        <main class="cms-shell cms-login">
            <section class="cms-card">
                <a class="cms-home-link" href="index.php">← Terug naar de website</a>
                <h1>CMS inloggen</h1>
                <?php if ($errorMessage !== ''): ?>
                    <p class="cms-message cms-error" role="alert"><?= $escape($errorMessage) ?></p>
                <?php endif; ?>
                <form method="post" action="cms.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="login">
                    <label>Gebruikersnaam
                        <input type="text" name="username" autocomplete="username" required>
                    </label>
                    <label>Wachtwoord
                        <input type="password" name="password" autocomplete="current-password" required>
                    </label>
                    <button class="cms-button" type="submit">Inloggen</button>
                </form>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

require_once __DIR__ . '/connection.php';
if (!isset($conn) || !$conn instanceof PDO) {
    http_response_code(503);
    $errorMessage = 'De database is niet beschikbaar. Controleer de databaseverbinding.';
}

$timestampList = [];
$timestamp = null;
$informationImages = [];
$tabImages = [];
if (isset($conn) && $conn instanceof PDO) {
    try {
        $timestampList = $conn->query(
            'SELECT id, video_time_seconds, title
            FROM video_timestamps
            ORDER BY video_time_seconds ASC, id ASC'
        )->fetchAll(PDO::FETCH_ASSOC);

        if ($timestampId !== null) {
            $statement = $conn->prepare(
                'SELECT id, video_time_seconds, title, `information`, latitude, longitude
                FROM video_timestamps
                WHERE id = ?'
            );
            $statement->execute([$timestampId]);
            $timestamp = $statement->fetch(PDO::FETCH_ASSOC) ?: null;

            if ($timestamp !== null) {
                $informationImages = cmsLoadImages(
                    $conn,
                    $timestampId,
                    'video_timestamp_information_images'
                );
                $tabImages = cmsLoadImages($conn, $timestampId, 'video_timestamp_content');
            }
        }
    } catch (PDOException $e) {
        error_log('Unable to load CMS data: ' . $e->getMessage());
        $errorMessage = 'De tijdstippen of afbeeldingen konden niet worden geladen.';
    }
}

$displayValue = static function (string $key, $fallback = '') use ($formValues, $timestamp) {
    if (array_key_exists($key, $formValues)) {
        return $formValues[$key];
    }
    return $timestamp[$key] ?? $fallback;
};
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CMS | Het Utrechts Archief</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="cms-page">
    <main class="cms-shell">
        <header class="cms-header">
            <div>
                <p class="cms-eyebrow">HET UTRECHTS ARCHIEF</p>
                <h1>Beheer de film</h1>
            </div>
            <form method="post" action="cms.php">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="action" value="logout">
                <button class="cms-button cms-button-secondary" type="submit">Uitloggen</button>
            </form>
        </header>

        <?php if ($errorMessage !== ''): ?>
            <p class="cms-message cms-error" role="alert"><?= $escape($errorMessage) ?></p>
        <?php elseif ($noticeMessage !== ''): ?>
            <p class="cms-message cms-success" role="status"><?= $escape($noticeMessage) ?></p>
        <?php endif; ?>

        <div class="cms-layout">
            <nav class="cms-card cms-list" aria-label="Tijdstippen">
                <h2>Tijdstippen</h2>
                <?php if (count($timestampList) === 0): ?>
                    <p>Er zijn nog geen tijdstippen toegevoegd.</p>
                <?php else: ?>
                    <ul>
                        <?php foreach ($timestampList as $item): ?>
                            <li>
                                <a class="<?= (int) $item['id'] === $timestampId ? 'is-selected' : '' ?>"
                                   href="cms.php?id=<?= (int) $item['id'] ?>">
                                    <span><?= $escape($item['title']) ?></span>
                                    <small>ID <?= (int) $item['id'] ?></small>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </nav>

            <section class="cms-card cms-editor">
                <?php if ($timestamp === null): ?>
                    <h2>Selecteer een tijdstip</h2>
                    <p>Kies links een tijdstip om de informatie en foto’s te beheren.</p>
                <?php else: ?>
                    <h2><?= $escape($timestamp['title']) ?></h2>
                    <form method="post" action="cms.php?id=<?= (int) $timestampId ?>">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                        <input type="hidden" name="action" value="save_timestamp">
                        <input type="hidden" name="timestamp_id" value="<?= (int) $timestampId ?>">
                        <div class="cms-form-grid">
                            <label>Tijd in de video (seconden)
                                <input type="number" name="video_time_seconds" min="0" step="0.001"
                                       value="<?= $escape($displayValue('video_time_seconds')) ?>" required>
                            </label>
                            <label>Titel
                                <input type="text" name="title" maxlength="255"
                                       value="<?= $escape($displayValue('title')) ?>" required>
                            </label>
                            <label>Latitude (optioneel)
                                <input type="number" name="latitude" min="-90" max="90" step="any"
                                       value="<?= $escape($displayValue('latitude')) ?>">
                            </label>
                            <label>Longitude (optioneel)
                                <input type="number" name="longitude" min="-180" max="180" step="any"
                                       value="<?= $escape($displayValue('longitude')) ?>">
                            </label>
                        </div>
                        <label>Informatie
                            <textarea name="information" rows="7"><?= $escape($displayValue('information')) ?></textarea>
                        </label>
                        <button class="cms-button" type="submit">Informatie opslaan</button>
                    </form>

                    <?php
                    $imageGroups = [
                        [
                            'title' => 'Foto’s onder de informatie',
                            'kind' => 'information',
                            'images' => $informationImages,
                            'action' => 'upload_information_images',
                            'input' => 'information_images',
                        ],
                        [
                            'title' => 'Foto’s in de tabs',
                            'kind' => 'tab',
                            'images' => $tabImages,
                            'action' => 'upload_tab_images',
                            'input' => 'tab_images',
                        ],
                    ];
                    ?>
                    <?php foreach ($imageGroups as $group): ?>
                        <section class="cms-image-group">
                            <h3><?= $escape($group['title']) ?></h3>
                            <?php if (count($group['images']) > 0): ?>
                                <div class="cms-image-grid">
                                    <?php foreach ($group['images'] as $image): ?>
                                        <article class="cms-image-item">
                                            <img src="<?= $escape($image['public_path']) ?>"
                                                 alt="<?= $escape($image['caption'] ?: 'Timestampfoto') ?>">
                                            <p><?= $escape($image['caption'] ?: 'Geen bijschrift') ?></p>
                                            <form method="post" action="cms.php?id=<?= (int) $timestampId ?>">
                                                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="action" value="delete_image">
                                                <input type="hidden" name="timestamp_id" value="<?= (int) $timestampId ?>">
                                                <input type="hidden" name="image_id" value="<?= (int) $image['id'] ?>">
                                                <input type="hidden" name="image_kind" value="<?= $escape($group['kind']) ?>">
                                                <button class="cms-button cms-button-danger" type="submit">Verwijderen</button>
                                            </form>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p>Nog geen foto’s toegevoegd.</p>
                            <?php endif; ?>

                            <form class="cms-upload-form" method="post" enctype="multipart/form-data"
                                  action="cms.php?id=<?= (int) $timestampId ?>">
                                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                <input type="hidden" name="action" value="<?= $escape($group['action']) ?>">
                                <input type="hidden" name="timestamp_id" value="<?= (int) $timestampId ?>">
                                <label>Nieuwe foto’s (JPG, PNG of WebP; maximaal 10 foto’s van 8 MB per keer)
                                    <input type="file" name="<?= $escape($group['input']) ?>[]"
                                           accept="image/jpeg,image/png,image/webp" multiple required>
                                </label>
                                <label>Bijschrift voor deze upload (optioneel)
                                    <input type="text" name="caption" maxlength="255">
                                </label>
                                <button class="cms-button" type="submit">Foto’s uploaden</button>
                            </form>
                        </section>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>
    </main>
</body>
</html>
