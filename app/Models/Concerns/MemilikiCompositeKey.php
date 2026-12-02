<?php

namespace App\Models\Concerns;

trait MemilikiCompositeKey
{
    public function getIncrementing(): bool
    {
        return false;
    }

    public function getKeyType(): string
    {
        return 'string';
    }

    protected function setKeysForSaveQuery($query)
    {
        foreach ($this->compositeKeys() as $key) {
            $value = $this->getOriginal($key);
            if ($value === null) {
                $value = $this->getAttribute($key);
            }
            $query->where($key, '=', $value);
        }

        return $query;
    }

    /**
     * Daftar kolom pembentuk Composite Primary Key.
     *
     * @return array<int, string>
     */
    abstract protected function compositeKeys(): array;
}
