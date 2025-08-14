<?php

// Detect if script is running from command line or browser
$runningFromCli = (php_sapi_name() === 'cli');

if ($runningFromCli) {
    // Command line mode
    if ($argc < 3) {
        echo "Usage: php kieren.php points.csv output.geojson\n";
        exit;
    }
    $csvFile = $argv[1];
    $geojsonFile = $argv[2];
} else {
    // Browser mode
    if (!isset($_GET['input']) || !isset($_GET['output'])) {
        die("Usage: ?input=points.csv&output=output.geojson");
    }
    $csvFile = $_GET['input'];
    $geojsonFile = $_GET['output'];
}

// File to log invalid rows
$rejectLog = 'rejects.log';
file_put_contents($rejectLog, ''); // Reset log file

// Check if CSV exists
if (!file_exists($csvFile)) {
    die("CSV file not found: $csvFile");
}

// Read and parse the CSV
$points = [];
if (($fp = fopen($csvFile, 'r')) !== false) {
    $headers = fgetcsv($fp); // First row: header names
    $map = array_flip($headers); // Map column name to index

    while (($line = fgetcsv($fp)) !== false) {
        $lat = $line[$map['lat']] ?? null;
        $lon = $line[$map['lon']] ?? null;
        $timeStr = $line[$map['timestamp']] ?? null;

        // Validation checks
        if (
            !is_numeric($lat) || !is_numeric($lon) ||
            $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180 ||
            strtotime($timeStr) === false
        ) {
            // Invalid row → log to rejects.log
            file_put_contents($rejectLog, implode(",", $line) . "\n", FILE_APPEND);
            continue;
        }

        // Store valid point
        $points[] = [
            'device_id' => $line[$map['device_id']],
            'lat' => (float) $lat,
            'lon' => (float) $lon,
            'ts' => strtotime($timeStr),
            'timestamp' => $timeStr
        ];
    }
    fclose($fp);
}

// Sort points by timestamp
usort($points, function ($a, $b) {
    return $a['ts'] <=> $b['ts'];
});

// Function to calculate distance between two points (Haversine formula)
function distKm($la1, $lo1, $la2, $lo2)
{
    $R = 6371; // Earth radius in km
    $dLat = deg2rad($la2 - $la1);
    $dLon = deg2rad($lo2 - $lo1);
    $a = sin($dLat / 2) * sin($dLat / 2) +
        cos(deg2rad($la1)) * cos(deg2rad($la2)) *
        sin($dLon / 2) * sin($dLon / 2);
    return $R * (2 * atan2(sqrt($a), sqrt(1 - $a)));
}

// Split points into trips
$trips = [];
$currentTrip = [];
$previousPoint = null;

foreach ($points as $p) {
    if ($previousPoint) {
        $gapMinutes = ($p['ts'] - $previousPoint['ts']) / 60;
        $gapDistance = distKm($previousPoint['lat'], $previousPoint['lon'], $p['lat'], $p['lon']);

        // Start new trip if big time gap OR large distance jump
        if ($gapMinutes > 25 || $gapDistance > 2) {
            if (count($currentTrip) > 1) {
                $trips[] = $currentTrip;
            }
            $currentTrip = [];
        }
    }
    $currentTrip[] = $p;
    $previousPoint = $p;
}
// Add last trip
if (count($currentTrip) > 1) {
    $trips[] = $currentTrip;
}

// Prepare GeoJSON output
$colors = ["#ff0000", "#00ff00", "#0000ff", "#ff00ff", "#00ffff", "#ffa500"];
$features = [];

foreach ($trips as $i => $trip) {
    $totalDistance = 0;
    $maxSpeed = 0;

    // Calculate trip stats
    for ($j = 1; $j < count($trip); $j++) {
        $dist = distKm($trip[$j - 1]['lat'], $trip[$j - 1]['lon'], $trip[$j]['lat'], $trip[$j]['lon']);
        $totalDistance += $dist;
        $hours = ($trip[$j]['ts'] - $trip[$j - 1]['ts']) / 3600;
        if ($hours > 0) {
            $speed = $dist / $hours;
            if ($speed > $maxSpeed) $maxSpeed = $speed;
        }
    }

    $durationMinutes = ($trip[count($trip) - 1]['ts'] - $trip[0]['ts']) / 60;
    $avgSpeed = $durationMinutes > 0 ? $totalDistance / ($durationMinutes / 60) : 0;

    // Build coordinates for GeoJSON
    $coords = [];
    foreach ($trip as $point) {
        $coords[] = [$point['lon'], $point['lat']];
    }

    // Add trip as a GeoJSON feature
    $features[] = [
        "type" => "Feature",
        "properties" => [
            "trip_id" => "trip_" . ($i + 1),
            "total_distance_km" => round($totalDistance, 3),
            "duration_min" => round($durationMinutes, 1),
            "avg_speed_kmh" => round($avgSpeed, 2),
            "max_speed_kmh" => round($maxSpeed, 2),
            "color" => $colors[$i % count($colors)]
        ],
        "geometry" => [
            "type" => "LineString",
            "coordinates" => $coords
        ]
    ];
}

// Combine everything into a GeoJSON structure
$outputData = [
    "type" => "FeatureCollection",
    "features" => $features
];

// Save the GeoJSON file
file_put_contents($geojsonFile, json_encode($outputData, JSON_PRETTY_PRINT));

echo "GeoJSON written to $geojsonFile\n";
echo "Rejects logged to $rejectLog\n";
