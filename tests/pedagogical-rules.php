<?php

declare(strict_types=1);
require __DIR__ . '/../src/Gid/Domain/Service/PedagogicalRules.php';
use App\Gid\Domain\Service\PedagogicalRules as R;

$n = 0;
foreach (['ASSESSMENT' => null,'ALERT' => 'ASSESSMENT','INTERVENTION' => 'ALERT','OUTCOME' => 'INTERVENTION'] as $k => $p) {
    R::assertParent($k, $p);
    $n++;
}
foreach ([['ALERT',null],['OUTCOME','ASSESSMENT'],['INVALID',null]] as [$k,$p]) {
    try {
        R::assertParent($k, $p);
        throw new RuntimeException('Expected rejection');
    } catch (InvalidArgumentException) {
        $n++;
    }
}
foreach (['',str_repeat('a', 12001)] as $s) {
    try {
        R::text($s);
        throw new RuntimeException('Expected rejection');
    } catch (InvalidArgumentException) {
        $n++;
    }
}
if (R::text('  prueba  ') !== 'prueba') {
    throw new RuntimeException('Normalization');
} echo ++$n," checks passed\n";
