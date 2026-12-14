<?php
// Returns mapStateId – exactly as Origo frontend expects

function createMapState($dbh): never
{
    $maxBodyBytes = 1024 * 1024;
    if (isset($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > $maxBodyBytes) {
        http_response_code(413);
        echo json_encode(['error' => 'Karttillståndet är för stort']);
        exit;
    }

    $rawBody = file_get_contents('php://input', false, null, 0, $maxBodyBytes + 1);
    if ($rawBody === false || strlen($rawBody) > $maxBodyBytes) {
        http_response_code(413);
        echo json_encode(['error' => 'Karttillståndet är för stort']);
        exit;
    }

    $input = json_decode($rawBody, true);

    if ($input === null && json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltig JSON']);
        exit;
    }

    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['error' => 'Ogiltigt karttillstånd']);
        exit;
    }

    $stateJson = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $referer = $_SERVER['HTTP_REFERER'] ?? null;

    if ($referer !== null) {
        $referer = parse_url($referer, PHP_URL_SCHEME) . '://' .
                   parse_url($referer, PHP_URL_HOST) .
                   parse_url($referer, PHP_URL_PATH);
    }

    // Generate UUID v4 with cryptographically secure randomness – compatible with character varying
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $new_id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

    $table = getMapStatesTable($dbh);

    $sql = "INSERT INTO $table (mapstate_id, state, created, mapurl) VALUES ($1, $2, NOW(), $3) RETURNING mapstate_id";

    $result = pg_query_params($dbh, $sql, array($new_id, $stateJson, $referer));

    if (!$result) {
        http_response_code(500);
        echo json_encode(['error' => 'Kunde inte spara mapstate']);
        exit;
    }

    $row = pg_fetch_assoc($result);
    echo json_encode(['mapStateId' => $row['mapstate_id']]);
    exit;
}
