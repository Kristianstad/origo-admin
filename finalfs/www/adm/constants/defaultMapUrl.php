<?php

// Default URL template for the "Öppna karta" button in manage.php when a map's url field is empty.
// The {map} placeholder is replaced with the map id (with '#' encoded as '%23').
// Relative paths are resolved from /adm/, so '../' points to the web root.
// Common alternatives:
//   '../{map}.html'      - <map>.html in the web root (default)
//   '../{map}/'          - <map>/ in the web root
//   '../maps/{map}.html' - maps/<map>.html
//   '../maps/{map}/'     - maps/<map>/
$defaultMapUrl = '../{map}.html';
