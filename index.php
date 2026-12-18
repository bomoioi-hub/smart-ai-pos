<?php

/*
 | Front controller untuk akses tanpa "/public" (mis. http://localhost/smartmart-ai-pos/ di XAMPP).
 | Bila Apache diarahkan langsung ke folder public/ (VirtualHost), file ini tidak dipakai.
 */
require __DIR__.'/public/index.php';
