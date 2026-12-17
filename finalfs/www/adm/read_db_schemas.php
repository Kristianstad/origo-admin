<?php
/*
read_db_schemas.php
 ├─ includeDirectory("./functions/common")
 ├─ includeDirectory("./functions/read_db_schemas")
 ├─ reads $_GET['database'], then unsets $_GET defensively so helpers cannot read further query params
 ├─ dbh()                                    [common] → connects to the CONFIGURATION database
 ├─ allFromTable(...) + arrayColumnSearch(...)  [common] → looks up connection string for $database
 ├─ dbh($connectionString)                   [common] → connects to THE EXTERNAL database
 ├─ schemaNamesFromDb($dbh)                  [read_db_schemas] → lists schemas in the external database
 └─ for each schema: INSERT ... ON CONFLICT DO NOTHING into the configuration database's schemas table
      (parameterized SQL via pg_query_params)
*/

// Tell browsers to not cache response
header("Cache-Control: must-revalidate, max-age=0, s-maxage=0, no-cache, no-store");

// Expose specific functions
require_once("./functions/includeDirectory.php");

// Expose all functions in given folders
includeDirectory("./functions/common");
includeDirectory("./functions/read_db_schemas");

$database = $_GET['database'] ?? '';
unset($_GET);

if ($database === '') {
    http_response_code(400);
    exit('Missing database parameter');
}

$dbh_config = dbh();
$configSchema = configValue('configSchema');

$connectionString = arrayColumnSearch(
    $database,
    'database_id',
    allFromTable($dbh_config, $configSchema, 'databases')
)['connectionstring'] ?? null;

if ($connectionString === null) {
    pg_close($dbh_config);
    http_response_code(404);
    exit('Database not found');
}

$dbh = dbh($connectionString);
unset($connectionString);

foreach (schemaNamesFromDb($dbh) as $schemaName) {
    // Parameterized SQL – avoid SQL injection
    $schemaId = $database . '.' . $schemaName;
    $sql = "INSERT INTO {$configSchema}.schemas(schema_id) VALUES ($1) ON CONFLICT (schema_id) DO NOTHING;";
    $result = pg_query_params($dbh_config, $sql, [$schemaId]);

    if (!$result) {
        $error = pg_last_error($dbh_config);
        pg_close($dbh);
        pg_close($dbh_config);
        error_log("Error in SQL query: " . $error);
        http_response_code(500);
        exit('Database error');
    }
}

pg_close($dbh);
pg_close($dbh_config);

// Optional: return a simple OK if the caller expects a response
// header('Content-Type: text/plain; charset=utf-8');
// echo 'OK';
