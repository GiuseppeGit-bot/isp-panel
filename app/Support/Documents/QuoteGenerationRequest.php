<?php

namespace App\Support\Documents;

use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use App\Models\User;

final readonly class QuoteGenerationRequest
{
    /**
     * @param  array<string, string>  $manualValues  Valori compilati a mano dall'operatore, indicizzati per chiave del placeholder (es. 'offer.name' => 'Fibra 1G').
     */
    public function __construct(
        public DocumentTemplate $template,
        public CustomerSite $site,
        public User $operator,
        public array $manualValues = [],
    ) {}
}
