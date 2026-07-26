<?php
$dir = __DIR__ . '/app/Models';
$files = scandir($dir);
foreach ($files as $file) {
    if (str_ends_with($file, '.php')) {
        $path = $dir . '/' . $file;
        $content = file_get_contents($path);
        if (!str_contains($content, '$guarded') && !str_contains($content, '$fillable')) {
            $content = str_replace('use HasFactory;', "use HasFactory;\n    protected \$guarded = [];", $content);
            file_put_contents($path, $content);
            echo "Updated $file\n";
        }
    }
}
