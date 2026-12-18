<?php

// Mỗi slice sở hữu routes/<slice>.php; file nào chưa có thì bỏ qua.
foreach (['foundation', 'auth', 'shop', 'admin'] as $slice) {
    $file = base_path("routes/{$slice}.php");
    if (file_exists($file)) {
        require $file;
    }
}
