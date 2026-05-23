<?php
$dir = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__));
$issues = [];

// Patterns to search for
$patterns = [
    'TODO' => '/\bTODO\b/i',
    'FIXME' => '/\bFIXME\b/i',
    'Empty Link' => '/href=[\'"]#(.*?)[\'"]/',
    'Placeholder Text' => '/Lorem ipsum/i',
    'Hardcoded localhost' => '/http:\/\/localhost/i',
    'Missing Image' => '/src=[\'"][\'"]/i',
    'Empty style' => '/style=[\'"][\'"]/i',
    'console.log' => '/console\.log\(/i',
    'var_dump' => '/var_dump\(/i',
    'print_r' => '/print_r\(/i'
];

foreach ($dir as $file) {
    if ($file->isDir()) continue;
    $ext = pathinfo($file->getFilename(), PATHINFO_EXTENSION);
    if (!in_array($ext, ['php', 'css', 'js', 'html'])) continue;
    
    // Skip vendor/logs/tmp etc
    $path = $file->getPathname();
    if (strpos($path, 'vendor') !== false || strpos($path, '.git') !== false || strpos($path, 'tmp') !== false) continue;

    $content = file_get_contents($path);
    $lines = explode("\n", $content);
    
    foreach ($lines as $lineNum => $line) {
        foreach ($patterns as $type => $pattern) {
            if (preg_match($pattern, $line, $matches)) {
                
                // Allow specific empty links if they contain onclick etc.
                if ($type === 'Empty Link' && (strpos($line, 'onclick') !== false || strpos($line, 'data-') !== false || strpos((string)$matches[1], 'tab') !== false || strpos((string)$matches[1], 'modal') !== false)) {
                     continue; 
                }
                
                // Ignore commented out localhost
                if ($type === 'Hardcoded localhost' && strpos(trim($line), '//') === 0) continue;
                if ($type === 'var_dump' && strpos(trim($line), '//') === 0) continue;
                if ($type === 'print_r' && strpos(trim($line), '//') === 0) continue;

                $issues[] = [
                    'file' => str_replace(__DIR__ . DIRECTORY_SEPARATOR, '', $path),
                    'line' => $lineNum + 1,
                    'type' => $type,
                    'content' => trim($line)
                ];
            }
        }
    }
}

// Group by file
$grouped = [];
foreach ($issues as $issue) {
    $grouped[$issue['file']][] = $issue;
}

echo "=== Code Quality & Link Scan Results ===\n\n";

if (empty($grouped)) {
    echo "No obvious issues found!\n";
} else {
    foreach ($grouped as $file => $fileIssues) {
        echo "File: $file\n";
        echo str_repeat("-", strlen($file) + 6) . "\n";
        foreach ($fileIssues as $i) {
            echo "Line {$i['line']} | [{$i['type']}] -> " . substr($i['content'], 0, 80) . (strlen($i['content']) > 80 ? '...' : '') . "\n";
        }
        echo "\n";
    }
}
?>
