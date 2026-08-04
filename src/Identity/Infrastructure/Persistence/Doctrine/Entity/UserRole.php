<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_roles')]
#[ORM\Index(
    name: 'idx_user_role_tenant',
    columns: ['tenant_id']
)]
#[ORM\Index(
    name: 'fk_user_role_role',
    columns: ['role_id']
)]
final class UserRole
{
    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(
        name: 'tenant_id',
        referencedColumnName: 'id',
        nullable: false
    )]
    private Tenant $tenant;

    #[ORM\Id]
    #[ORM\ManyToOne(
        targetEntity: User::class,
        inversedBy: 'roleAssignments'
    )]
    #[ORM\JoinColumn(
        name: 'user_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'CASCADE'
    )]
    private User $user;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Role::class)]
    #[ORM\JoinColumn(
        name: 'role_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'CASCADE'
    )]
    private Role $role;

    #[ORM\Column(
        name: 'assigned_at',
        type: 'datetime_immutable',
        columnDefinition: 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'
    )]
    private \DateTimeImmutable $assignedAt;

    public function __construct(
        Tenant $tenant,
        User $user,
        Role $role
    ) {
        if (!$user->tenantId()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'El usuario no pertenece al tenant de la asignación.'
            );
        }

        if (
            $role->isTenantRole()
            && !$role->belongsToTenant($tenant->id())
        ) {
            throw new \InvalidArgumentException(
                'El rol pertenece a otro tenant.'
            );
        }

        $this->tenant = $tenant;
        $this->user = $user;
        $this->role = $role;
        $this->assignedAt = new \DateTimeImmutable();

        $user->addRoleAssignment($this);
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function user(): User
    {
        return $this->user;
    }

    public function role(): Role
    {
        return $this->role;
    }

    public function assignedAt(): \DateTimeImmutable
    {
        return $this->assignedAt;
    }
}
