<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ValidationException;
use App\Core\Validator;

final readonly class OrderInput
{
    /**
     * @param list<array{slug: string, size: ?string, quantity: int}> $items
     */
    public function __construct(
        public string $name,
        public string $phone,
        public string $email,
        public string $deliveryMethod,
        public string $city,
        public string $postalCode,
        public string $address,
        public string $notes,
        public array $items,
        public int $quotedTotalCents,
        public string $requestId,
    ) {
    }

    /** @param array<string, mixed> $json */
    public static function fromJson(array $json): self
    {
        $name = Validator::text(
            $json['name'] ?? null,
            'Име и фамилия',
            Validator::LIMITS['order_name'],
            'name'
        );
        $phone = Validator::phone($json['phone'] ?? null, 'phone');
        $email = Validator::email(
            $json['email'] ?? null,
            'Имейл',
            'email',
            Validator::LIMITS['email']
        );
        $deliveryMethod = Validator::oneOf(
            $json['deliveryMethod'] ?? null,
            ['delivery', 'pickup'],
            'deliveryMethod'
        );

        if ($deliveryMethod === 'pickup') {
            $city = '';
            $postalCode = '';
            $address = '';
        } else {
            $city = Validator::text(
                $json['city'] ?? null,
                'Населено място',
                Validator::LIMITS['city'],
                'city'
            );
            $address = Validator::text(
                $json['address'] ?? null,
                'Адрес за доставка',
                Validator::LIMITS['address'],
                'address'
            );
            $postalCode = Validator::text(
                $json['postalCode'] ?? '',
                'Пощенски код',
                Validator::LIMITS['postal_code'],
                'postalCode',
                false
            );
            if ($postalCode !== '' && preg_match('/^[0-9A-Za-z \-]*$/', $postalCode) !== 1) {
                throw new ValidationException('Невалиден пощенски код.', 'postalCode');
            }
        }

        $notes = Validator::text(
            $json['notes'] ?? '',
            'Допълнителни указания',
            Validator::LIMITS['notes'],
            'notes',
            false
        );

        if (($json['acknowledged'] ?? null) !== true) {
            throw new ValidationException(
                'Потвърдете, че сте запознати с общите условия и политиката за поверителност.',
                'acknowledged'
            );
        }

        $items = CartQuote::normalizeItems($json['items'] ?? null);
        if ($items === []) {
            throw new ValidationException('Количката е празна.', 'items');
        }

        $quoted = $json['quotedTotalCents'] ?? null;
        if (!is_int($quoted) || $quoted < 0) {
            throw new ValidationException('Невалидни данни.', 'quotedTotalCents');
        }

        $requestId = $json['requestId'] ?? null;
        if (!is_string($requestId)) {
            throw new ValidationException('Невалидни данни.', 'requestId');
        }
        $requestId = strtolower($requestId);
        if (
            preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
                $requestId
            ) !== 1
        ) {
            throw new ValidationException('Невалидни данни.', 'requestId');
        }

        return new self(
            $name,
            $phone,
            $email,
            $deliveryMethod,
            $city,
            $postalCode,
            $address,
            $notes,
            $items,
            $quoted,
            $requestId,
        );
    }

    public function hash(): string
    {
        $items = $this->items;
        usort(
            $items,
            static fn (array $a, array $b): int => strcmp(
                $a['slug'] . '|' . ($a['size'] ?? ''),
                $b['slug'] . '|' . ($b['size'] ?? '')
            )
        );

        $payload = [
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'deliveryMethod' => $this->deliveryMethod,
            'city' => $this->city,
            'postalCode' => $this->postalCode,
            'address' => $this->address,
            'notes' => $this->notes,
            'items' => $items,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Failed to encode order hash payload.');
        }
        return hash('sha256', $json);
    }
}
