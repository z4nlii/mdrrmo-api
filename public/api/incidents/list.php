<?php
declare(strict_types=1);

/**
 * PADRE BURGOS MDRRMO
 * INCIDENT LIST API
 *
 * GET /api/incidents/list.php
 *
 * Returns emergency reports from:
 * public.emergency_incidents
 */

// --------------------------------------------------
// 1. CORS CONFIGURATION
// --------------------------------------------------

$allowedOrigins = [
    'https://mdrrmo-constituents-gmjv.hatchable.site',
    'https://mdrrmo-command-oucx.hatchable.site'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}

header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json; charset=utf-8');

// --------------------------------------------------
// 2. JSON RESPONSE FUNCTION
// --------------------------------------------------

function respond(int $status, array $data): never
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES |
        JSON_UNESCAPED_UNICODE |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// --------------------------------------------------
// 3. HANDLE CORS PREFLIGHT
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// --------------------------------------------------
// 4. ALLOW GET REQUESTS ONLY
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');

    respond(405, [
        'success' => false,
        'message' => 'Use GET to retrieve emergency reports.'
    ]);
}

// --------------------------------------------------
// 5. DATABASE CONNECTION
// --------------------------------------------------

try {

    require_once __DIR__ . '/../../../src/db_connection.php';

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException(
            'Database connection helper was not loaded.'
        );
    }

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'Invalid database connection.'
        );
    }

    // --------------------------------------------------
    // 6. FETCH EMERGENCY INCIDENTS
    // --------------------------------------------------

    $sql = "
        SELECT
            incident_id,
            emergency_type,
            description,
            persons_affected,
            latitude,
            longitude,
            gps_accuracy,
            status,
            reported_at,
            updated_at

        FROM public.emergency_incidents

        ORDER BY
            reported_at DESC NULLS LAST,
            incident_id DESC

        LIMIT 500
    ";

    $stmt = $pdo->query($sql);

    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 7. NORMALIZE INCIDENT DATA
    // --------------------------------------------------

    foreach ($incidents as &$incident) {

        $incident['incident_id'] =
            (int) $incident['incident_id'];

        $incident['id'] =
            $incident['incident_id'];

        $incident['type'] =
            $incident['emergency_type'];

        $incident['persons_affected'] =
            (int) ($incident['persons_affected'] ?? 0);

        $incident['latitude'] =
            $incident['latitude'] !== null
                ? (float) $incident['latitude']
                : null;

        $incident['longitude'] =
            $incident['longitude'] !== null
                ? (float) $incident['longitude']
                : null;

        $incident['gps_accuracy'] =
            $incident['gps_accuracy'] !== null
                ? (float) $incident['gps_accuracy']
                : null;

        // Normalize incident status for the Command Center.
        $rawStatus = strtolower(
            trim((string) ($incident['status'] ?? 'reported'))
        );

        switch ($rawStatus) {

            case 'reported':
            case 'new':
            case 'pending':
                $incident['status'] = 'New';
                break;

            case 'acknowledged':
                $incident['status'] = 'Acknowledged';
                break;

            case 'under assessment':
            case 'assessing':
                $incident['status'] = 'Under Assessment';
                break;

            case 'dispatched':
                $incident['status'] = 'Dispatched';
                break;

            case 'resolved':
            case 'closed':
                $incident['status'] = 'Resolved';
                break;

            default:
                $incident['status'] =
                    ucfirst($rawStatus);
                break;
        }
    }

    unset($incident);

    // --------------------------------------------------
    // 8. RETURN SUCCESS RESPONSE
    // --------------------------------------------------

    respond(200, [
        'success' => true,
        'message' => 'Emergency reports retrieved successfully.',
        'count' => count($incidents),
        'incidents' => $incidents
    ]);

} catch (Throwable $e) {

    // Detailed error is available in Render logs.
    error_log(
        'MDRRMO Incident List API Error: ' .
        get_class($e) . ': ' .
        $e->getMessage()
    );

    respond(500, [
        'success' => false,
        'message' => 'Unable to retrieve emergency reports. Check the Render server logs.'
    ]);
}
