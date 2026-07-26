<?php
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('resources/views'));
$replacements = [
    // Backgrounds
    '/oklch\(0\.968 0\.009 85\)/' => 'var(--bg-app)',
    '/oklch\(0\.982 0\.007 85\)/' => 'var(--bg-sidebar)',
    '/oklch\(0\.995 0\.003 85\)/' => 'var(--bg-card)',
    '/oklch\(0\.978 0\.008 85\)/' => 'var(--bg-header)',
    '/oklch\(0\.95 0\.01 85\)/' => 'var(--bg-button)',
    '/oklch\(0\.9 0\.01 85\)/' => 'var(--bg-button-hover)',
    '/oklch\(0\.98 0\.006 85\)/' => 'var(--bg-card)',
    '/oklch\(0\.99 0\.004 85\)/' => 'var(--bg-card)',

    // Texts
    '/oklch\(0\.245 0\.015 55\)/' => 'var(--text-main)',
    '/oklch\(0\.18 0\.015 55\)/' => 'var(--text-main-hover)',
    '/oklch\(0\.4 0\.015 55\)/' => 'var(--text-muted)',
    '/oklch\(0\.5 0\.012 55\)/' => 'var(--text-muted)',
    '/oklch\(0\.58 0\.012 55\)/' => 'var(--text-muted)',
    '/oklch\(0\.63 0\.012 55\)/' => 'var(--text-muted)',
    '/oklch\(0\.65 0\.01 55\)/' => 'var(--text-muted)',

    // Borders
    '/oklch\(0\.28 0\.02 60 \/ 0\.14\)/' => 'var(--border-color)',
    '/oklch\(0\.28 0\.02 60 \/ 0\.16\)/' => 'var(--border-color)',
    '/oklch\(0\.28 0\.02 60 \/ 0\.1\)/' => 'var(--border-color)',
    '/oklch\(0\.28 0\.02 60 \/ 0\.2\)/' => 'var(--border-color)',
    '/oklch\(0\.28 0\.02 60 \/ 0\.28\)/' => 'var(--border-color)',
    '/oklch\(0\.28 0\.02 60 \/ 0\.04\)/' => 'var(--border-light)',
    '/oklch\(0\.28 0\.02 60 \/ 0\.06\)/' => 'var(--border-light)',
    '/oklch\(0\.28 0\.02 60 \/ 0\.05\)/' => 'var(--hover-bg)',

    // Accents
    '/oklch\(0\.5 0\.11 155\)/' => 'var(--accent)',
    '/oklch\(0\.52 0\.12 155\)/' => 'var(--accent-hover)',
];

foreach ($files as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $path = $file->getPathname();
        $content = file_get_contents($path);
        
        $newContent = preg_replace(array_keys($replacements), array_values($replacements), $content);
        
        // Also fix any hardcoded white backgrounds to bg-card if any (except in pdf.blade.php)
        if (!str_contains($path, 'pdf.blade.php')) {
             $newContent = str_replace('background:white', 'background:var(--bg-card)', $newContent);
             $newContent = str_replace('background:#fff', 'background:var(--bg-card)', $newContent);
             $newContent = str_replace('background: white', 'background: var(--bg-card)', $newContent);
             $newContent = str_replace('background: #fff', 'background: var(--bg-card)', $newContent);
        }
        
        if ($newContent !== $content) {
            file_put_contents($path, $newContent);
            echo "Updated: $path\n";
        }
    }
}
echo "Done!\n";
