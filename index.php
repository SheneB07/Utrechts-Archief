<?php
$timestamps = [];
$timestampLoadError = false;

require_once __DIR__ . '/connection.php';

if (isset($conn) && $conn instanceof PDO) {
    try {
        $statement = $conn->query(
            'SELECT id, video_time_seconds, title, `information`, latitude, longitude
            FROM video_timestamps
            ORDER BY video_time_seconds ASC, id ASC'
        );
        $timestamps = $statement->fetchAll(PDO::FETCH_ASSOC);

        if (count($timestamps) > 0) {
            $timestampIds = array_map('intval', array_column($timestamps, 'id'));
            $placeholders = implode(', ', array_fill(0, count($timestampIds), '?'));
            $imagesByTimestamp = [];
            $informationImagesByTimestamp = [];
            $assetsRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'assets');
            $loadImages = static function (string $tableName) use (
                $conn,
                $timestampIds,
                $placeholders,
                $assetsRoot
            ): array {
                $imageStatement = $conn->prepare(
                    'SELECT timestamp_id, image_path, caption
                    FROM ' . $tableName . '
                    WHERE timestamp_id IN (' . $placeholders . ')
                    ORDER BY timestamp_id ASC, sort_order ASC, id ASC'
                );
                $imageStatement->execute($timestampIds);
                $imagesByTimestamp = [];

                foreach ($imageStatement->fetchAll(PDO::FETCH_ASSOC) as $image) {
                    $storedPath = (string) $image['image_path'];
                    $resolvedPath = realpath(
                        __DIR__ . DIRECTORY_SEPARATOR .
                        str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $storedPath)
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
                        error_log('Ignored video timestamp image with an invalid or missing assets path.');
                        continue;
                    }

                    $publicPath = 'assets/' . substr($resolvedPath, strlen($assetsRoot) + 1);
                    $publicPath = str_replace(DIRECTORY_SEPARATOR, '/', $publicPath);
                    $imagesByTimestamp[(int) $image['timestamp_id']][] = [
                        'image_path' => $publicPath,
                        'caption' => $image['caption'],
                    ];
                }

                return $imagesByTimestamp;
            };

            try {
                $imagesByTimestamp = $loadImages('video_timestamp_content');
            } catch (PDOException $e) {
                error_log('Unable to load video timestamp tab images: ' . $e->getMessage());
            }

            try {
                $informationImagesByTimestamp = $loadImages('video_timestamp_information_images');
            } catch (PDOException $e) {
                error_log('Unable to load video timestamp information images: ' . $e->getMessage());
            }

            foreach ($timestamps as &$timestamp) {
                $timestamp['images'] = $imagesByTimestamp[(int) $timestamp['id']] ?? [];
                $timestamp['information_images'] =
                    $informationImagesByTimestamp[(int) $timestamp['id']] ?? [];
            }
            unset($timestamp);
        }
    } catch (PDOException $e) {
        error_log('Unable to load video timestamps: ' . $e->getMessage());
        $timestamps = [];
        $timestampLoadError = true;
    }
} else {
    $timestampLoadError = true;
}

$timestampJson = json_encode(
    $timestamps,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);
if ($timestampJson === false) {
    error_log('Unable to encode video timestamps: ' . json_last_error_msg());
    $timestampJson = '[]';
    $timestampLoadError = true;
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Langs de werf | De Oude Gracht</title>
    <link rel="stylesheet" href="/Utrechts-Archief/style.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
</head>
<body id="top">
    <?php include __DIR__ . '/includes/header.php'; ?>

    <main>
        <section class="preview-container">
            <img src="assets/preview.png" id="preview-img" alt="De Oude Gracht in Utrecht">
            <div class="title-container">
                <div class="preview-title">
                    <p class="preview-kicker">DE</p>
                    <h1>OUDEGRACHT</h1>
                </div>
            </div>
            <a class="preview-video-button" href="#oudegracht-video">
                Bekijk de film
                <span aria-hidden="true">→</span>
            </a>
        </section>

        <section class="geschiedenis-container" id="geschiedenis">
            <div class="geschiedenis-row">
                <div class="geschiedenis-column">
                    <p class="eyebrow">01 - DE GESCHIEDENIS</p>
                </div>
                <div class="geschiedenis-column">
                    <h1 class="history-title">Utrecht groeide vanuit het water</h1>
                    <p class="history-copy">Wat begon als een aftakking van de Rijn, werd de economische ruggengraat van de stad. Nergens anders vind je de kenmerkende combinatie van gracht, werven en werfkelders.</p>
                </div>
            </div>
        </section>

        <section class="information-container" id="film">
            <div class="film-heading">
                <div>
                    <p class="eyebrow">02 - BEKIJK DE FILM</p>
                    <h1 class="film-title">LANGS DE WERF</h1>
                </div>
                <p class="film-intro">Tussen de Gaardbrug en de Bezembrug ligt een bijzonder stuk van de Utrechtse Oudegracht. Je
                vindt er historische bruggen, oude handelshuizen, werfkelders en sporen van het middeleeuwse
                handelsleven. Een aantal plekken worden tijdens het boottochtje uitgelicht:</p>
            </div>

            <div class="video-experience">
                <div class="video-main">
                    <div class="video-container">
                        <video id="oudegracht-video" controls playsinline preload="metadata">
                            <source src="video/oudegracht.mp4" type="video/mp4">
                            Je browser ondersteunt deze video niet.
                        </video>
                    </div>
                </div>

                <aside class="video-sidebar">
                    <section class="timestamp-panel" aria-labelledby="timestamp-heading">
                        <h2 id="timestamp-heading">In deze film</h2>
                        <?php if ($timestampLoadError): ?>
                            <p class="timeline-message" role="status">De tijdlijn is nu niet beschikbaar.</p>
                        <?php elseif (count($timestamps) === 0): ?>
                            <p class="timeline-message" role="status">Er zijn nog geen momenten toegevoegd.</p>
                        <?php else: ?>
                            <ol class="timestamp-list" id="timestamp-list">
                                <?php foreach ($timestamps as $index => $timestamp): ?>
                                    <?php
                                    $seconds = (float) $timestamp['video_time_seconds'];
                                    $timeLabel = gmdate($seconds >= 3600 ? 'H:i:s' : 'i:s', (int) $seconds);
                                    ?>
                                    <li class="timestamp-item">
                                        <div class="timestamp-item-heading">
                                            <button class="timestamp-button" type="button" data-index="<?= (int) $index ?>">
                                                <span class="timestamp-time"><?= $escape($timeLabel) ?></span>
                                                <span class="timestamp-title"><?= $escape($timestamp['title']) ?></span>
                                            </button>
                                            <button class="timestamp-info-toggle" type="button"
                                                    data-index="<?= (int) $index ?>"
                                                    aria-expanded="false"
                                                    aria-controls="timestamp-info-<?= (int) $index ?>"
                                                    aria-label="Toon informatie over <?= $escape($timestamp['title']) ?>">
                                                <span class="timestamp-info-menu-icon" aria-hidden="true">
                                                    <span></span>
                                                    <span></span>
                                                    <span></span>
                                                </span>
                                            </button>
                                        </div>
                                        <div class="timestamp-info-content"
                                             id="timestamp-info-<?= (int) $index ?>"
                                             role="region"
                                             aria-labelledby="timestamp-info-title-<?= (int) $index ?>"
                                             hidden>
                                            <h3 class="timestamp-info-title"
                                                id="timestamp-info-title-<?= (int) $index ?>">
                                                <?= $escape($timestamp['title']) ?>
                                            </h3>
                                            <p class="timestamp-information">
                                                <?= $escape($timestamp['information']) ?>
                                            </p>
                                            <div class="timestamp-info-images"></div>
                                            <div class="details-tabs" role="tablist"
                                                 aria-label="Afbeeldingen bij <?= $escape($timestamp['title']) ?>"></div>
                                            <div class="details-tab-panels"></div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>
                    </section>

                    <section class="map-panel" aria-labelledby="map-heading">
                        <h2 id="map-heading">Locatie in de film</h2>
                        <div id="route-map" role="region" aria-label="Kaart met de route langs de Oude Gracht"></div>
                        <p id="map-status" class="map-status" aria-live="polite">Locaties worden geladen.</p>
                    </section>
                </aside>
            </div>
        </section>
    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>

    <script>
        window.videoTimestamps = <?= $timestampJson ?>;
    </script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="video-experience.js"></script>
</body>
</html>
