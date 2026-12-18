<?php

declare(strict_types=1);
require __DIR__ . '/../src/Gid/Domain/Service/CurricularContent.php';
$c = new App\Gid\Domain\Service\CurricularContent();
$input = array_fill_keys(['title','competencies','outcomes','criteria','methodology','dua','resources'], ' ejemplo ');
if ($c->normalize('AREA', $input)['title'] !== 'ejemplo') {
    throw new RuntimeException('normalize');
}
echo "PASS normalize\n";
foreach ([fn() => $c->normalize('AREA', []),fn() => $c->normalize('AREA', $input + ['extra' => 'x']),fn() => $c->normalize('INVALID', $input),fn() => $c->assertWeek('2026-11-24', new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30')),fn() => $c->assertWeek('2026-12-07', new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30'))] as $i => $test) {
    try {
        $test();
    } catch (InvalidArgumentException $e) {
        echo "PASS reject $i\n";
        continue;
    } throw new RuntimeException('Expected rejection');
}
$c->assertWeek('2026-11-23', new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30'));
echo "PASS week\n";
