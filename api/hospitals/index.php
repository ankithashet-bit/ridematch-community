<?php
/**
 * RideMatch - API: Hospitals List
 * GET /api/hospitals/index.php?lat=&lng=
 *
 * Returns list of Mysuru hospitals with coordinates, phone, and optional distance.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/fare.php';

$pLat = isset($_GET['lat']) ? (float) $_GET['lat'] : null;
$pLng = isset($_GET['lng']) ? (float) $_GET['lng'] : null;

$fallbackHospitals = [
    [
        'id'      => 1,
        'name'    => 'Apollo BGS Hospital',
        'lat'     => 12.2858,
        'lng'     => 76.6278,
        'phone'   => '+91 821 2568888',
        'address' => 'Adhichunchanagiri Road, Kuvempunagar, Mysuru'
    ],
    [
        'id'      => 2,
        'name'    => 'Columbia Asia (Manipal) Hospital',
        'lat'     => 12.3385,
        'lng'     => 76.6534,
        'phone'   => '+91 821 3989896',
        'address' => 'Bangalore-Mysore Ring Road Junction, Bannimantap, Mysuru'
    ],
    [
        'id'      => 3,
        'name'    => 'K.R. Hospital (Govt Medical College)',
        'lat'     => 12.3138,
        'lng'     => 76.6499,
        'phone'   => '+91 821 2520102',
        'address' => 'Sayyaji Rao Road, Medar Block, Yadavagiri, Mysuru'
    ],
    [
        'id'      => 4,
        'name'    => 'JSS Hospital',
        'lat'     => 12.2982,
        'lng'     => 76.6575,
        'phone'   => '+91 821 2335555',
        'address' => 'Mahatma Gandhi Road, Agrahara, Mysuru'
    ],
    [
        'id'      => 5,
        'name'    => 'Narayana Multispeciality Hospital',
        'lat'     => 12.3312,
        'lng'     => 76.6853,
        'phone'   => '+91 821 7122222',
        'address' => 'CA-2, RS Naidu Nagar, Devanur 2nd Stage, Mysuru'
    ],
    [
        'id'      => 6,
        'name'    => 'Cauvery Heart & Multi-Speciality Hospital',
        'lat'     => 12.3021,
        'lng'     => 76.6811,
        'phone'   => '+91 821 2477777',
        'address' => 'Siddartha Layout, Alanahalli Ring Road, Mysuru'
    ]
];

$hospitals = [];

try {
    $pdo = get_db_connection();
    $stmt = $pdo->query("SELECT id, name, lat, lng, phone, address FROM hospitals ORDER BY id ASC");
    if ($stmt) {
        $rows = $stmt->fetchAll();
        if (!empty($rows)) {
            $hospitals = $rows;
        }
    }
} catch (Exception $e) {
    // If table not migrated yet, use fallback
    $hospitals = [];
}

if (empty($hospitals)) {
    $hospitals = $fallbackHospitals;
}

$results = [];
foreach ($hospitals as $h) {
    $hLat = (float) $h['lat'];
    $hLng = (float) $h['lng'];
    $distKm = null;
    $etaMin = null;

    if ($pLat !== null && $pLng !== null) {
        $distKm = haversine_distance($pLat, $pLng, $hLat, $hLng);
        $etaMin = max(1, round(($distKm / 30.0) * 60.0 + 1.0)); // Emergency travel ETA ~30 km/h
    }

    $results[] = [
        'id'          => (int) $h['id'],
        'name'        => $h['name'],
        'lat'         => $hLat,
        'lng'         => $hLng,
        'phone'       => $h['phone'],
        'address'     => $h['address'],
        'distance_km' => $distKm !== null ? round($distKm, 2) : null,
        'eta_min'     => $etaMin
    ];
}

// Sort by distance if passenger coordinates are given
if ($pLat !== null && $pLng !== null) {
    usort($results, function($a, $b) {
        return ($a['distance_km'] <=> $b['distance_km']);
    });
}

json_response([
    'hospitals' => $results
]);
