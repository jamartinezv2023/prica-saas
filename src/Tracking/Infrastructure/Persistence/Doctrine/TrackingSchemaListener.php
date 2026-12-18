<?php

declare(strict_types=1);

namespace App\Tracking\Infrastructure\Persistence\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

#[AsDoctrineListener(event: 'postGenerateSchema')]
final class TrackingSchemaListener
{
    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        $schema = $event->getSchema();
        if (!$schema->hasTable('tracking_records')) {
            return;
        }
        $table = $schema->getTable('tracking_records');
        foreach ([
            'tenant' => ['tenant_id', 'tenants', false],
            'student' => ['student_id', 'students', false],
            'author_user' => ['author_user_id', 'users', false],
            'academic_group' => ['academic_group_id', 'academic_groups', true],
            'subject' => ['subject_id', 'subjects', true],
            'evidence' => ['evidence_id', 'evidences', true],
        ] as $name => [$column, $target, $nullable]) {
            $fk = 'fk_tracking_' . $name;
            if ($name !== 'tenant' && !$table->hasIndex($fk)) {
                $table->addIndex([$column], $fk);
            }
            if (!$table->hasForeignKey($fk)) {
                $table->addForeignKeyConstraint($target, [$column], ['id'], $nullable ? ['onDelete' => 'SET NULL'] : [], $fk);
            }
        }
    }
}
