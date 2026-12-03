
<?php
declare(strict_types=1);

/**
 * PADRE BURGOS MDRRMO
 * INCIDENT LIST API
 *
 * Endpoint:
 * https://mdrrmo-api-1-a3z8.onrender.com/api/incidents/list.php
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
header('Content-Type: application/json; charset=utf-8');

// --------------------------------------------------
// 2. HANDLE PREFLIGHT REQUEST
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// --------------------------------------------------
// 3. ALLOW GET ONLY
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use GET.'
    ]);

    exit;
}

// --------------------------------------------------
// 4. DATABASE CONNECTION
// --------------------------------------------------

try {

    require_once __DIR__ . '/../../../src/db_connection.php';

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException(
            'Database connection function not found.'
        );
    }

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'Invalid database connection.'
        );
    }

    // --------------------------------------------------
    // 5. FETCH INCIDENT REPORTS
    // --------------------------------------------------

    $sql = "
        SELECT
            incident_id AS id,
            emergency_type AS type,
            description,
            persons_affected,
            latitude,
            longitude,
            reported_at,
            photo_path,
            CASE
                WHEN LOWER(COALESCE(status, 'reported'))
                    IN ('reported', 'new', 'pending')
                    THEN 'New'

                WHEN LOWER(COALESCE(status, ''))
                    IN ('acknowledged')
                    THEN 'Acknowledged'

                WHEN LOWER(COALESCE(status, ''))
                    IN ('under assessment', 'assessing')
                    THEN 'Under Assessment'

                WHEN LOWER(COALESCE(status, ''))
                    IN ('dispatched')
                    THEN 'Dispatched'

                WHEN LOWER(COALESCE(status, ''))
                    IN ('resolved', 'closed')
                    THEN 'Resolved'

                ELSE COALESCE(status, 'New')
            END AS status

        FROM public.emergency_incidents

        ORDER BY
            reported_at DESC NULLS LAST,
            incident_id DESC

        LIMIT 500
    ";

    $stmt = $pdo->query($sql);

    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 6. NORMALIZE RESPONSE DATA
    // --------------------------------------------------

    foreach ($incidents as &$incident) {

        $incident['id'] = (int) $incident['id'];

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

        $incident['photo_path'] =
            $incident['photo_path'] ?? null;
    }

    unset($incident);

    // --------------------------------------------------
    // 7. RETURN JSON RESPONSE
    // --------------------------------------------------

    http_response_code(200);

    echo json_encode(
        [
            'success' => true,
            'count' => count($incidents),
            'incidents' => $incidents
        ],
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

} catch (Throwable $e) {

    // Log the actual error in Render logs.
    error_log(
        'MDRRMO Incident List API Error: ' .
        $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to retrieve incident reports.'
    ]);
}
