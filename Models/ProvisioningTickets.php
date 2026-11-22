<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Models;

use MikoPBX\Modules\Models\ModulesModelsBase;

/**
 * @Indexes(
 *     [name='qr_ticket_id', columns=['id'], type='UNIQUE'],
 *     [name='qr_ticket_digest', columns=['digest'], type='UNIQUE'],
 *     [name='qr_ticket_employee_owner', columns=['employee', 'owner'], type=''],
 *     [name='qr_ticket_expires', columns=['expires'], type='']
 * )
 */
final class ProvisioningTickets extends ModulesModelsBase
{
    /**
     * @Primary
     * @Column(type="string", length=32, nullable=false)
     */
    public ?string $id = null;

    /** @Column(type="string", length=255, nullable=false) */
    public ?string $owner = '';

    /** @Column(type="string", length=32, nullable=false) */
    public ?string $employee = '';

    /** @Column(type="string", length=255, nullable=false) */
    public ?string $binding = '';

    /** @Column(type="string", length=20, nullable=false) */
    public ?string $profile = '';

    /** @Column(type="string", length=20, nullable=false) */
    public ?string $mode = '';

    /** @Column(type="string", length=64, nullable=true) */
    public ?string $digest = null;

    /** @Column(type="text", nullable=false) */
    public ?string $options = '';

    /** @Column(type="integer", nullable=false) */
    public ?int $created = 0;

    /** @Column(type="integer", nullable=false) */
    public ?int $expires = 0;

    /** @Column(type="integer", nullable=true) */
    public ?int $redeemed = null;

    /** @Column(type="integer", nullable=true) */
    public ?int $revoked = null;

    public function initialize(): void
    {
        $this->setSource('m_ProvisioningTickets');
        parent::initialize();
    }
}
