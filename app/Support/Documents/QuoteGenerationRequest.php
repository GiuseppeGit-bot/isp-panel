<?php

namespace App\Support\Documents;

use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use App\Models\ServicePlan;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class QuoteGenerationRequest
{
    public function __construct(
        public DocumentTemplate $template,
        public CustomerSite $site,
        public ServicePlan $servicePlan,
        public User $operator,
        public ?float $setupPrice = null,
        public ?CarbonImmutable $validUntil = null,
        public ?string $notes = null,
    ) {}
}
