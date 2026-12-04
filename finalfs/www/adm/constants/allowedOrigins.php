<?php

// Allowed CORS origins (array of strings).
// Supports:
//   '*'                          - allow any origin (default)
//   'https://kartor.example.com' - exact origin
//   'https://*.example.com'      - domain and subdomains over the specified scheme
//   '*.example.com'              - domain and subdomains over http or https
// Restrict to your Origo origin(s) in production.
$allowedOrigins = ['*'];
