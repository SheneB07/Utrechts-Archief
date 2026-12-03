<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/Utrechts-Archief/style.css">
</head>

<?php include 'includes/header.php';?>

<body>
    <div class="preview-container">
        <img src="assets/preview.png" id="preview-img">
        <div class="title-container">
            <div class="preview-title">
                <h1>DE</h1>
                <h2>OUDEGRACHT</h2>
            </div>
        </div>
    </div>
    <div class="geschiedenis-container">
        <div class="geschiedenis-row">
            <div class="geschiedenis-column">
                <h1 style="color: #c4b877; font-size: 20px;">01 - DE GESCHIEDENIS</h1>
            </div>
            <div class="geschiedenis-column">
                <h1 style="color: #002458; font-size: 90px;">Utrecht groeide vanuit het water</h1>
                <p style="font-size: 20px;">Wat begon als een aftakking van de Rijn, werd de economische ruggengraat van de stad. Nergens anders vind je de kenmerkende combinatie van gracht, werven en werfkelders.</p>
            </div>
        </div>
    </div>
    <div class="video-container">
         <div class="video-row">
         <div class="video-column">
            <h1 style="color: #c4b877; font-size: 20px;">02 - DE BEKIJK DE FILM</h1>
            <h1 style="font-size: 60px;">LANGS DE WERF</h1>
         </div>
         <div class="video-column">
            <video id="oudegracht-video" autoplay muted loop playsinline>
                <source src="./assets/oudegracht.mp4" type="video/mp4">
                Your browser does not support video.
            </video>
         </div>   
         </div>
    </div>
</body>
</html>