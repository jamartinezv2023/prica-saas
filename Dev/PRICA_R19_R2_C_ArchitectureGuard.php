<?php

declare(strict_types=1);

/**
 * PRICA R19-R2-C: read-only architecture regression gate.
 * Usage: php PRICA_R19_R2_C_ArchitectureGuard.php C:\\prica_saas_2026
 * No database, Symfony bootstrap, or writes.
 */
$root = $argv[1] ?? '';
$src = rtrim($root, "\\/") . DIRECTORY_SEPARATOR . 'src';
if ($root === '' || !is_dir($src)) {
    fwrite(STDERR, "ERROR=SOURCE_DIRECTORY_MISSING\n");
    exit(2);
}
$modules = ['Academic', 'Identity', 'Tenant', 'Tracking', 'Evidence', 'Commercial', 'Sync'];
$allowed = [
    'Academic/Application/Import/EnrollmentImportGuard.php|Tenant|App\\Tenant\\Infrastructure\\Persistence\\Doctrine\\Entity\\Tenant',
    'Academic/Application/Import/GroupRosterCsvImporter.php|Tenant|App\\Tenant\\Infrastructure\\Persistence\\Doctrine\\Entity\\Tenant',
    'Academic/Application/Security/TeacherAssignmentAccessPolicy.php|Identity|App\\Identity\\Infrastructure\\Persistence\\Doctrine\\Entity\\User',
    'Evidence/Application/Query/EvidenceSearch.php|Academic|App\\Academic\\Infrastructure\\Persistence\\Doctrine\\Entity\\AcademicGrade',
    'Evidence/Application/Query/EvidenceSearch.php|Academic|App\\Academic\\Infrastructure\\Persistence\\Doctrine\\Entity\\AcademicGroup',
    'Evidence/Application/Query/EvidenceSearch.php|Academic|App\\Academic\\Infrastructure\\Persistence\\Doctrine\\Entity\\Student',
    'Evidence/Application/Query/EvidenceSearch.php|Academic|App\\Academic\\Infrastructure\\Persistence\\Doctrine\\Entity\\AcademicPeriod',
    'Evidence/Application/Query/EvidenceSearch.php|Academic|App\\Academic\\Infrastructure\\Persistence\\Doctrine\\Entity\\Subject',
    'Evidence/Application/Query/EvidenceSearch.php|Academic|App\\Academic\\Infrastructure\\Persistence\\Doctrine\\Entity\\SubjectArea',
    'Evidence/Application/Query/EvidenceSearch.php|Tenant|App\\Tenant\\Infrastructure\\Persistence\\Doctrine\\Entity\\Campus',
    'Evidence/Application/Query/EvidenceSearch.php|Tenant|App\\Tenant\\Infrastructure\\Persistence\\Doctrine\\Entity\\Tenant',
];
$allowSet = array_fill_keys($allowed, true);
$found = [];
$violations = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));
    $parts = explode('/', $relative);
    $source = $parts[0];
    if (!in_array($source, $modules, true) || ($parts[1] ?? '') !== 'Application') {
        continue;
    }
    $contents = file_get_contents($file->getPathname());
    if ($contents === false) {
        fwrite(STDERR, "ERROR=FILE_READ_FAILED\n");
        exit(2);
    }
    $tokens = token_get_all($contents);
    $imports = [];
    $collect = false;
    $name = '';
    foreach ($tokens as $token) {
        if (is_array($token) && $token[0] === T_USE) {
            $collect = true;
            $name = '';
            continue;
        }
        if (!$collect) {
            continue;
        }
        if ($token === ';') {
            $collect = false;
            $imports[] = trim($name);
            continue;
        }
        if (is_array($token)) {
            $name .= $token[1];
        } else {
            $name .= $token;
        }
    }
    foreach ($imports as $import) {
        if (!preg_match('/^App\\\\([A-Za-z]+)\\\\Infrastructure\\\\([A-Za-z0-9_\\\\]+)/', $import, $matches)) {
            continue;
        }
        $target = $matches[1];
        if ($source === $target || !in_array($target, $modules, true)) {
            continue;
        }
        $fqcn = 'App\\' . $target . '\\Infrastructure\\' . $matches[2];
        $key = $relative . '|' . $target . '|' . $fqcn;
        $found[$key] = true;
        if (!isset($allowSet[$key])) {
            $violations[$key] = true;
        }
    }
}
ksort($violations);
echo "CYCLE=PRICA_R19_R2_C\nMODE=READ_ONLY_ARCHITECTURE_REGRESSION\n";
echo 'BASELINE_ALLOWED_COUNT=' . count($allowSet) . "\n";
echo 'CURRENT_CROSS_MODULE_APPLICATION_INFRASTRUCTURE_IMPORTS=' . count($found) . "\n";
foreach (array_keys($violations) as $key) {
    echo "NEW_FORBIDDEN_IMPORT=$key\n";
}
echo 'NEW_FORBIDDEN_IMPORT_COUNT=' . count($violations) . "\n";
echo "DATABASE_ACCESS=False\nFILES_MODIFIED=False\n";
echo 'STATUS=' . ($violations === [] ? 'PASS' : 'FAIL') . "\n";
exit($violations === [] ? 0 : 1);
