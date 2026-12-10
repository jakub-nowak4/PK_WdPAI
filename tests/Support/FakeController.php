<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Controller\AppController;
use App\Request;
use App\Service\Translator;

/*
Atrapa kontrolera do testów routera: zamiast renderować widok zapisuje wywołanie.
*/
final class FakeController extends AppController
{
    /** @var list<array{string, array<string, mixed>}> */
    public static array $calls = [];

    // Własny konstruktor: router wstrzykuje wszystkie typy z konstruktora, a test nie ma CurrentUserProvider (baza).
    public function __construct(Translator $translator)
    {
        parent::__construct($translator);
    }

    public function home(): void
    {
        self::$calls[] = ['home', []];
    }

    public function show(int $id, Request $request): void
    {
        self::$calls[] = ['show', ['id' => $id, 'request' => $request]];
    }

    public function create(): void
    {
        self::$calls[] = ['create', []];
    }

    public function slug(string $slug): void
    {
        self::$calls[] = ['slug', ['slug' => $slug]];
    }

    public function save(int $id): void
    {
        self::$calls[] = ['save', ['id' => $id]];
    }
}
