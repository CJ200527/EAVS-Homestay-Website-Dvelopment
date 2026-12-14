<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helpers.php';
header('Content-Type: application/xml; charset=utf-8');
$base = site_base_url();
if ($base === '') {
    $host = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $base = 'http://' . ($host !== '' ? $host : 'localhost');
}
$urls = [
    ['loc' => $base . '/index.php', 'priority' => '1.0', 'changefreq' => 'weekly'],
    ['loc' => $base . '/rooms.php', 'priority' => '0.9', 'changefreq' => 'weekly'],
    ['loc' => $base . '/booking.php', 'priority' => '0.9', 'changefreq' => 'weekly'],
    ['loc' => $base . '/contact.php', 'priority' => '0.6', 'changefreq' => 'monthly'],
    ['loc' => $base . '/terms.php', 'priority' => '0.5', 'changefreq' => 'monthly'],
    ['loc' => $base . '/find-booking.php', 'priority' => '0.4', 'changefreq' => 'monthly'],
];
try {
    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
        $rs = $conn->query("SELECT id, created_at FROM rooms WHERE status='active' ORDER BY id");
        while ($rs && ($r = $rs->fetch_assoc())) {
            $urls[] = ['loc' => $base . '/room-details.php?id=' . (int)$r['id'], 'priority' => '0.8', 'changefreq' => 'weekly', 'lastmod' => !empty($r['created_at']) ? date('c', strtotime($r['created_at'])) : ''];
        }
    }
} catch (Throwable $e) {}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n    <loc>" . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    if (!empty($u['lastmod'])) echo '    <lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1) . "</lastmod>\n";
    echo '    <changefreq>' . $u['changefreq'] . "</changefreq>\n    <priority>" . $u['priority'] . "</priority>\n  </url>\n";
}
echo "</urlset>\n";
