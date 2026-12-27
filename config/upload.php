<?php

return [
    /*
    | How much the upload page sends at the same time, in points (resources/js/Images/UploadBudget.js: a small image
    | costs 2, a medium one 3, a big one 6, so the default 6 is three small, two medium or one big at once). At least 1,
    | no upper limit: a bigger server can raise it in .env without rebuilding the JavaScript.
    */
    'budget_points' => max(1, (int) env('UPLOAD_BUDGET_POINTS', 6)),
];