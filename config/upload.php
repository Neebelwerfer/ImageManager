<?php

return [
    /*
    | How many images the upload page sends at the same time. At least 1, no upper limit:
    | a bigger server can raise it in .env without rebuilding the JavaScript.
    */
    'concurrency' => max(1, (int) env('UPLOAD_CONCURRENCY', 3)),
];