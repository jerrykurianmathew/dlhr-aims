<?php
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('resources/views'));
$replacements = [
    '/oklch\(0\.6 0\.012 55\)/' => 'var(--text-muted)',
    '/oklch\(0\.55 0\.012 55\)/' => 'var(--text-muted)',
    '/oklch\(0\.42 0\.03 40\)/' => 'var(--text-main)',
    '/oklch\(0\.5 0\.11 32\)/' => 'var(--accent)',
];

foreach ($files as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $path = $file->getPathname();
        $content = file_get_contents($path);
        
        $newContent = preg_replace(array_keys($replacements), array_values($replacements), $content);
        
        if ($newContent !== $content) {
            file_put_contents($path, $newContent);
            echo "Updated: $path\n";
        }
    }
}
echo "Done!\n";
