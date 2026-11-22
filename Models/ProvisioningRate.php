<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Models;

use MikoPBX\Modules\Models\ModulesModelsBase;

/**
 * @Indexes([name='qr_rate_id', columns=['id'], type='UNIQUE'])
 */
final class ProvisioningRate extends ModulesModelsBase
{
    /**
     * @Primary
     * @Column(type="string", length=80, nullable=false)
     */
    public ?string $id = null;

    /** @Column(type="integer", nullable=false) */
    public ?int $bucket = 0;

    /** @Column(type="integer", nullable=false) */
    public ?int $hits = 0;

    public function initialize(): void
    {
        $this->setSource('m_ProvisioningRate');
        parent::initialize();
    }
}
