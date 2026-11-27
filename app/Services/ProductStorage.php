<?php

namespace App\Services;

class ProductStorage
{
    protected string $filePath;

    public function __construct()
    {
        $this->filePath = storage_path('app/products.json');

        // Create file if it doesn't exist
        if (!file_exists($this->filePath)) {
            file_put_contents($this->filePath, json_encode([], JSON_PRETTY_PRINT));
        }
    }

    public function all(): array
    {
        $data = json_decode(file_get_contents($this->filePath), true);
        if (!is_array($data)) return [];

        // Sort by submitted_at ascending
        usort($data, fn($a, $b) => strcmp($a['submitted_at'], $b['submitted_at']));

        return $data;
    }

    public function add(string $name, int $quantity, float $price): array
    {
        $products = $this->all();

        $product = [
            'id'           => uniqid('prod_', true),
            'name'         => $name,
            'quantity'     => $quantity,
            'price'        => round($price, 2),
            'total'        => round($quantity * $price, 2),
            'submitted_at' => now()->format('Y-m-d H:i:s'),
        ];

        $products[] = $product;
        $this->save($products);

        return $product;
    }

    public function update(string $id, string $name, int $quantity, float $price): ?array
    {
        $products = $this->all();

        foreach ($products as &$product) {
            if ($product['id'] === $id) {
                $product['name']     = $name;
                $product['quantity'] = $quantity;
                $product['price']    = round($price, 2);
                $product['total']    = round($quantity * $price, 2);
                $this->save($products);
                return $product;
            }
        }

        return null;
    }

    public function delete(string $id): bool
    {
        $products = $this->all();
        $filtered = array_values(array_filter($products, fn($p) => $p['id'] !== $id));

        if (count($filtered) === count($products)) return false;

        $this->save($filtered);
        return true;
    }

    public function grandTotal(): float
    {
        return round(array_sum(array_column($this->all(), 'total')), 2);
    }

    private function save(array $products): void
    {
        file_put_contents($this->filePath, json_encode($products, JSON_PRETTY_PRINT));
    }
}
