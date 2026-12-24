<?php
/**
 * RideMatch - Safe Places API
 * GET /api/safe_places/index.php?lat=...&lng=...&type=hospital|police
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/fare.php';

$lat = isset($_GET['lat']) ? (float) $_GET['lat'] : 12.3051;
$lng = isset($_GET['lng']) ? (float) $_GET['lng'] : 76.6551;
$filterType = isset($_GET['type']) ? strtolower(trim($_GET['type'])) : '';

$pdo = get_db_connection();

// Static fallback places in Mysuru
$defaultPlaces = [
    // 6 Hospitals
    ['id' => 1, 'name' => 'Apollo BGS Hospital', 'type' => 'hospital', 'lat' => 12.2858, 'lng' => 76.6278, 'phone' => '+91 821 2568888', 'address' => 'Adhichunchanagiri Road, Kuvempunagar, Mysuru'],
    ['id' => 2, 'name' => 'Columbia Asia (Manipal) Hospital', 'type' => 'hospital', 'lat' => 12.3385, 'lng' => 76.6534, 'phone' => '+91 821 3989896', 'address' => 'Bangalore-Mysore Ring Road Junction, Bannimantap, Mysuru'],
    ['id' => 3, 'name' => 'K.R. Hospital (Govt Medical College)', 'type' => 'hospital', 'lat' => 12.3138, 'lng' => 76.6499, 'phone' => '+91 821 2520102', 'address' => 'Sayyaji Rao Road, Medar Block, Yadavagiri, Mysuru'],
    ['id' => 4, 'name' => 'JSS Hospital', 'type' => 'hospital', 'lat' => 12.2982, 'lng' => 76.6575, 'phone' => '+91 821 2335555', 'address' => 'Mahatma Gandhi Road, Agrahara, Mysuru'],
    ['id' => 5, 'name' => 'Narayana Multispeciality Hospital', 'type' => 'hospital', 'lat' => 12.3312, 'lng' => 76.6853, 'phone' => '+91 821 7122222', 'address' => 'CA-2, RS Naidu Nagar, Devanur 2nd Stage, Mysuru'],
    ['id' => 6, 'name' => 'Cauvery Heart & Multi-Speciality Hospital', 'type' => 'hospital', 'lat' => 12.3021, 'lng' => 76.6811, 'phone' => '+91 821 2477777', 'address' => 'Siddartha Layout, Alanahalli Ring Road, Mysuru'],
    // 3 Police Stations
    ['id' => 7, 'name' => 'Devaraja Police Station', 'type' => 'police', 'lat' => 12.3105, 'lng' => 76.6515, 'phone' => '+91 821 2418306', 'address' => 'Sayyaji Rao Rd, Devaraja Mohalla, Shivarampet, Mysuru'],
    ['id' => 8, 'name' => 'Lakshmipuram Police Station', 'type' => 'police', 'lat' => 12.2960, 'lng' => 76.6450, 'phone' => '+91 821 2418310', 'address' => 'JLB Road, Chamundipuram, Lakshmipuram, Mysuru'],
    ['id' => 9, 'name' => 'Kuvempunagar Police Station', 'type' => 'police', 'lat' => 12.2880, 'lng' => 76.6310, 'phone' => '+91 821 2418324', 'address' => 'Double Road, Kuvempu Nagara, Mysuru']
];

$places = [];
try {
    $where = "";
    $params = [];
    if (!empty($filterType) && in_array($filterType, ['hospital', 'police'])) {
        $where = "WHERE type = :t";
        $params[':t'] = $filterType;
    }
    $stmt = $pdo->prepare("SELECT id, name, type, lat, lng, phone, address FROM safe_places {$where} ORDER BY id ASC");
    $stmt->execute($params);
    $dbRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($dbRows)) {
        $places = $dbRows;
    }
} catch (Exception $e) {}

if (empty($places)) {
    $places = $defaultPlaces;
    if (!empty($filterType)) {
        $places = array_values(array_filter($places, fn($p) => $p['type'] === $filterType));
    }
}

// Calculate distance and urban ETA from query point
foreach ($places as &$p) {
    $pLat = (float) $p['lat'];
    $pLng = (float) $p['lng'];
    $dist = haversine_distance($lat, $lng, $pLat, $pLng);
    $p['distance_km'] = round($dist, 2);
    $p['eta_min'] = max(1, round(($dist / 28.0) * 60.0 + 1.5));
}
unset($p);

// Sort by distance (closest first)
usort($places, fn($a, $b) => $a['distance_km'] <=> $b['distance_km']);

json_response([
    'places' => $places,
    'count'  => count($places)
]);
