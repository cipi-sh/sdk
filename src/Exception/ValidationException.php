<?php

declare(strict_types=1);

namespace Cipi\Sdk\Exception;

class ValidationException extends CipiException
{
    /**
     * Laravel validation bag when the panel returns `errors`.
     *
     * @return array<string, mixed>
     */
    public function errors(): array
    {
        $errors = $this->body['errors'] ?? [];

        return is_array($errors) ? $errors : [];
    }

    /**
     * True when a forge (GitHub, GitLab…) did not take what the panel sent it,
     * as apps()->regenerateDeployKey() can meet: the body's forge_refused.
     * Nothing changed on the server; hint() names the way on.
     */
    public function forgeRefused(): bool
    {
        return ($this->body['forge_refused'] ?? false) === true;
    }

    /**
     * What the panel suggests next, when it says: "manual" after a forge
     * refused a deploy key (regenerateDeployKey($app, manual: true)).
     */
    public function hint(): ?string
    {
        $hint = $this->body['hint'] ?? null;

        return is_string($hint) && $hint !== '' ? $hint : null;
    }
}
