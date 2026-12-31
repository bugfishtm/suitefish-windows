<?php
// Keeps this folder in git and in the package, and prevents a listing on a web server.
http_response_code(404);
header("Location: ../");
