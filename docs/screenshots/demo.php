<?php

declare(strict_types=1);

/**
 * Demo API behind the README screenshots - a fictional bookshop.
 *
 *   php -S localhost:8123 docs/screenshots/demo.php
 *
 * Serves the docs at /docs and answers the few requests "Try it out" makes.
 */

namespace Bookshop;

use ApexDocs\ApexDocs;
use ApexDocs\Attribute\ApiResponse;
use ApexDocs\Attribute\Deprecated;
use ApexDocs\Attribute\Endpoint;
use ApexDocs\Attribute\Group;
use ApexDocs\Attribute\NoSecurity;
use ApexDocs\Attribute\PathParam;
use ApexDocs\Attribute\QueryParam;
use ApexDocs\Attribute\RequestBody;
use ApexDocs\Attribute\ResponseHeader;
use ApexDocs\Attribute\Schema;
use ApexDocs\Attribute\Security;
use ApexDocs\Config;
use ApexDocs\Http\SpecPayload;
use ApexDocs\Http\UiRenderer;
use ApexDocs\Route\ArrayRouteCollection;

require __DIR__.'/../../vendor/autoload.php';

enum BookFormat: string
{
    case Hardcover = 'hardcover';
    case Paperback = 'paperback';
    case Ebook = 'ebook';
}

enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Shipped = 'shipped';
}

#[Schema(description: 'A person who wrote at least one book.')]
final class Author
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?string $biography,
    ) {}
}

#[Schema(description: 'A title in the catalogue.')]
final class Book
{
    /** @param  string[]  $genres */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $isbn,
        public readonly float $price,
        public readonly BookFormat $format,
        public readonly Author $author,
        public readonly array $genres,
        public readonly ?\DateTimeImmutable $published_at,
    ) {}
}

#[Schema(description: 'One title within an order.')]
final class OrderLine
{
    public function __construct(
        public readonly int $book_id,
        public readonly int $quantity,
    ) {}
}

#[Schema(description: 'What a customer sends at checkout.', example: [
    'lines' => [['book_id' => 42, 'quantity' => 2]],
    'shipping_address' => '12 Harbour Lane',
    'coupon' => 'SPRING10',
])]
final class PlaceOrder
{
    /** @param  OrderLine[]  $lines */
    public function __construct(
        public readonly array $lines,
        public readonly string $shipping_address,
        public readonly ?string $coupon = null,
    ) {}
}

#[Schema(description: 'A placed order.')]
final class Order
{
    /** @param  OrderLine[]  $lines */
    public function __construct(
        public readonly int $id,
        public readonly OrderStatus $status,
        public readonly float $total,
        public readonly array $lines,
        public readonly \DateTimeImmutable $created_at,
    ) {}
}

#[Group(name: 'Books', description: 'Browse and manage the catalogue.')]
final class BookController
{
    #[Endpoint(summary: 'List books', description: 'Returns the catalogue, newest first.')]
    #[NoSecurity]
    #[QueryParam(name: 'format', description: 'Only this format', enum: ['hardcover', 'paperback', 'ebook'])]
    #[QueryParam(name: 'search', description: 'Match against title and author', example: 'lighthouse')]
    #[QueryParam(name: 'page', type: 'integer', description: 'Page number', example: 1)]
    #[ApiResponse(status: 200, description: 'A page of books', resource: Book::class, collection: true)]
    public function index(): void {}

    #[Endpoint(summary: 'Get a book', description: 'Looks up one title by its catalogue number.')]
    #[NoSecurity]
    #[PathParam(name: 'id', type: 'integer', description: 'Catalogue number', example: 42)]
    #[ApiResponse(status: 200, description: 'The book', resource: Book::class)]
    #[ApiResponse(status: 404, description: 'No such book')]
    public function show(int $id): void {}

    #[Endpoint(summary: 'Add a book')]
    #[Security(scheme: 'bearerAuth')]
    #[RequestBody(class: Book::class)]
    #[ApiResponse(status: 201, description: 'Book added', resource: Book::class)]
    public function store(): void {}

    #[Endpoint(summary: 'Remove a book')]
    #[Security(scheme: 'bearerAuth')]
    #[PathParam(name: 'id', type: 'integer', description: 'Catalogue number', example: 42)]
    #[ApiResponse(status: 204, description: 'Book removed')]
    public function destroy(int $id): void {}
}

#[Group(name: 'Orders', description: 'Checkout and order tracking.')]
#[Security(scheme: 'bearerAuth')]
final class OrderController
{
    #[Endpoint(summary: 'List orders')]
    #[QueryParam(name: 'status', description: 'Only this status', enum: ['pending', 'paid', 'shipped'])]
    #[ApiResponse(status: 200, description: 'Your orders', resource: Order::class, collection: true)]
    public function index(): void {}

    #[Endpoint(
        summary: 'Place an order',
        description: "Reserves stock and creates the order as `pending`.\n\nStock is held for **15 minutes**; an unpaid order is released after that.",
    )]
    #[RequestBody(class: PlaceOrder::class, description: 'The books to buy and where to send them.')]
    #[ResponseHeader(name: 'Location', description: 'URL of the new order', example: '/api/orders/1001')]
    #[ApiResponse(status: 201, description: 'Order placed', resource: Order::class)]
    #[ApiResponse(status: 409, description: 'A title is out of stock')]
    public function store(): void {}

    #[Endpoint(summary: 'Track an order')]
    #[PathParam(name: 'id', type: 'integer', description: 'Order number', example: 1001)]
    #[ApiResponse(status: 200, description: 'The order', resource: Order::class)]
    public function show(int $id): void {}
}

#[Group(name: 'Authors', description: 'The people behind the books.')]
#[NoSecurity]
final class AuthorController
{
    #[Endpoint(summary: 'List authors')]
    #[ApiResponse(status: 200, description: 'All authors', resource: Author::class, collection: true)]
    public function index(): void {}

    #[Endpoint(summary: 'Search authors')]
    #[Deprecated(message: 'Use GET /api/authors', since: '2.0.0')]
    #[ApiResponse(status: 200, description: 'Matching authors', resource: Author::class, collection: true)]
    public function search(): void {}
}

$config = Config::fromArray([
    'title' => 'Bookshop API',
    'version' => '2.1.0',
    'description' => 'Browse the catalogue, place orders and track deliveries.',
    'servers' => [
        ['url' => 'http://localhost:8123', 'description' => 'Local'],
        ['url' => 'https://api.bookshop.example', 'description' => 'Production'],
    ],
    'security' => ['schemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer']]],
]);

$docs = ApexDocs::make($config)->routes(
    (new ArrayRouteCollection)
        ->add('GET', '/api/books', BookController::class.'@index')
        ->add('POST', '/api/books', BookController::class.'@store')
        ->add('GET', '/api/books/{id}', BookController::class.'@show')
        ->add('DELETE', '/api/books/{id}', BookController::class.'@destroy')
        ->add('GET', '/api/orders', OrderController::class.'@index')
        ->add('POST', '/api/orders', OrderController::class.'@store')
        ->add('GET', '/api/orders/{id}', OrderController::class.'@show')
        ->add('GET', '/api/authors', AuthorController::class.'@index')
        ->add('GET', '/api/authors/search', AuthorController::class.'@search'),
);

$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (preg_match('#^/api/books/(\d+)$#', $path, $m) === 1) {
    header('Content-Type: application/json');
    echo json_encode(['data' => [
        'id' => (int) $m[1],
        'title' => 'The Lighthouse Atlas',
        'isbn' => '978-0-00-000000-2',
        'price' => 18.5,
        'format' => 'paperback',
        'author' => ['id' => 7, 'name' => 'Mara Ellison', 'biography' => null],
        'genres' => ['travel', 'history'],
        'published_at' => '2024-03-12T00:00:00+00:00',
    ]], JSON_THROW_ON_ERROR);

    return;
}

$payload = match ($path) {
    '/docs' => SpecPayload::html((new UiRenderer)->render('/docs/spec.json', $config, $_GET['theme'] ?? null)),
    '/docs/spec.json' => SpecPayload::json($docs),
    '/docs/spec.yaml' => SpecPayload::yaml($docs),
    '/docs/postman' => SpecPayload::postman($docs),
    '/docs/insomnia' => SpecPayload::insomnia($docs),
    '/docs/bruno' => SpecPayload::bruno($docs),
    default => null,
};

if ($payload === null) {
    http_response_code(404);

    return;
}

header('Content-Type: '.$payload->contentType);
echo $payload->body;
