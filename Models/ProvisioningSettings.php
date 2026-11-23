<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Models;

use MikoPBX\Modules\Models\ModulesModelsBase;

/**
 * @Indexes([name='qr_settings_id', columns=['id'], type='UNIQUE'])
 */
final class ProvisioningSettings extends ModulesModelsBase
{
    /**
     * @Primary
     * @Column(type="string", length=16, nullable=false)
     */
    public ?string $id = null;

    /** @Column(type="string", length=1024, nullable=false) */
    public ?string $settings = null;

    public function initialize(): void
    {
        $this->setSource('m_ProvisioningSettings');
        parent::initialize();
    }
}
