<?php $page = $page ?? '';
$metaTitle = $metaTitle ?? "EAV's Homestay - Camiguin";
$metaDescription = $metaDescription ?? "Oceanfront 2-room homestay in Catohugan, Mahinog, Camiguin. Book direct from ₱3,000/night with free Wi-Fi and a free 1-day scooter with Room 1.";
$metaImage = $metaImage ?? 'assets/images/outside/Eavs Homestay Outside View angle 1.jpg';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<title><?php echo htmlspecialchars($metaTitle, ENT_QUOTES, 'UTF-8'); ?></title>
<meta name="description" content="<?php echo htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8'); ?>">
<meta name="theme-color" content="#0A4A7A">
<meta property="og:type" content="website">
<meta property="og:site_name" content="EAV's Homestay">
<meta property="og:title" content="<?php echo htmlspecialchars($metaTitle, ENT_QUOTES, 'UTF-8'); ?>">
<meta property="og:description" content="<?php echo htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8'); ?>">
<meta property="og:image" content="<?php echo htmlspecialchars($metaImage, ENT_QUOTES, 'UTF-8'); ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="assets/images/logo.jpg">
<?php if(!empty($preloadImage)): ?><link rel="preload" as="image" href="<?php echo htmlspecialchars($preloadImage,ENT_QUOTES,'UTF-8'); ?>" fetchpriority="high"><?php endif; ?>
<link href="assets/vendor/bootstrap.min.css?v=20251017" rel="stylesheet">
<!-- Offline mode: local Bootstrap. CDN fallback (needs internet): https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css -->
<link href="assets/css/style.css?v=20261214a" rel="stylesheet">
<link href="assets/css/uploads.css?v=20261208c" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg sticky-top eav-nav">
  <div class="container-fluid px-4">
    <a class="navbar-brand fw-bold" href="index.php"><img src="assets/images/logo.jpg" alt="EAV's Homestay logo" class="brand-logo"> EAV's Homestay</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-controls="nav" aria-expanded="false" aria-label="Toggle navigation"><span class="toggler-bars" aria-hidden="true"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav mx-auto">
        <li class="nav-item"><a class="nav-link" href="index.php">Home</a></li>
        <li class="nav-item"><a class="nav-link" href="index.php#about">About Us</a></li>
        <li class="nav-item"><a class="nav-link" href="index.php#amenities">Activities</a></li>
        <li class="nav-item"><a class="nav-link" href="rooms.php">Rooms</a></li>
        <li class="nav-item"><a class="nav-link" href="booking.php">Booking</a></li>
        <li class="nav-item"><a class="nav-link" href="index.php#contact">Contact</a></li>
        <li class="nav-item"><a class="nav-link" href="admin/login.php" onclick="openAdminCurtain();return false;">Admin</a></li>
      </ul>
      <a href="booking.php" class="btn btn-ocean btn-pill btn-arrow"><span>Book Now</span></a>
    </div>
  </div>
</nav>
<main>
