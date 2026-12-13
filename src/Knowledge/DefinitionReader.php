<?php
declare(strict_types=1);

namespace RunDef\Knowledge;

/** Read-only definition resolution, independent of mutable authoring storage. */
interface DefinitionReader
{
    public function list(?string $type = null): array;
    public function find(string $identifier, ?string $type = null): ?array;
    public function require(string $identifier, ?string $type = null): array;
}
