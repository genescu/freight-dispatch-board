<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class BoardPageTest extends DatabaseTestCase
{
    /**
     * Stateless CSRF: the token is a fixed marker; the same-origin check does the protection.
     */
    private const string STATELESS_TOKEN = 'csrf-token';

    private const array SAME_ORIGIN = [
        'HTTP_ORIGIN' => 'http://localhost',
    ];

    public function testTheBoardRendersEveryColumnAndTheFleet(): void
    {
        $page = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Created 5', 'Assigned 3', 'Picked up 2', 'In transit 3', 'Delivered 4', 'Failed 2'],
            $page->filter('.column__title')->each(static fn($title): string => preg_replace('/\s+/', ' ', trim($title->text())) ?? ''),
        );
        self::assertCount(19, $page->filter('.card'));
        self::assertCount(8, $page->filter('.fleet__vehicle'));
        self::assertCount(1, $page->filter('turbo-mercure-stream-source'));
        self::assertSelectorTextContains('#column-failed', 'Road closed after a landslide');
    }

    public function testCreatingFromTheFormRedirectsWithAMessage(): void
    {
        $this->client->request('POST', '/shipments', [
            '_token' => self::STATELESS_TOKEN,
            'origin' => 'Tartu',
            'destination' => 'Pärnu',
            'weightKg' => '120',
        ], server: self::SAME_ORIGIN);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/');
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Shipment created.');
        self::assertCount(1, $page->filter('#column-created .card')->reduce(static fn($card): bool => str_contains($card->text(), 'Tartu')));
    }

    public function testARefusedActionIsShownAsAnError(): void
    {
        $page = $this->client->request('GET', '/');
        $form = $page->filter('#column-created form')->first()->form();
        $this->client->submit($form, [
            'vehicleId' => $page->filter('#column-created select[name=vehicleId] option')->first()->attr('value') ?? '',
            'driverId' => $page->filter('#column-created select[name=driverId] option')->last()->attr('value') ?? '',
        ], self::SAME_ORIGIN);

        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=alert]', 'is already on the road with vehicle');
    }

    public function testBadInputIsExplained(): void
    {
        $this->client->request('POST', '/shipments', [
            '_token' => self::STATELESS_TOKEN,
            'origin' => 'Tartu',
            'destination' => 'Riga',
            'weightKg' => 'heavy',
        ], server: self::SAME_ORIGIN);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role=alert]', 'Weight must be a whole number of kilograms.');
    }

    public function testStepAndFailForms(): void
    {
        $page = $this->client->request('GET', '/');
        $this->client->submit($page->filter('#column-assigned .card__actions form')->first()->form(), [], self::SAME_ORIGIN);
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Pick up done.');
        self::assertCount(3, $page->filter('#column-picked_up .card'));

        $fail = $page->filter('#column-in_transit .card__fail form')->first()->form([
            'reason' => 'Bridge closed',
        ]);
        $this->client->submit($fail, [], self::SAME_ORIGIN);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Shipment marked as failed.');
        self::assertSelectorTextContains('#column-failed', 'Bridge closed');
    }

    public function testAForeignOriginIsRejected(): void
    {
        $this->client->request('POST', '/shipments', [
            '_token' => self::STATELESS_TOKEN,
            'origin' => 'Tartu',
            'destination' => 'Riga',
            'weightKg' => '1',
        ], server: [
            'HTTP_ORIGIN' => 'https://evil.example',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testAnUnknownShipmentIs404(): void
    {
        $this->client->request('POST', '/shipments/00000000-0000-4000-8000-000000000000/step/deliver', [
            '_token' => self::STATELESS_TOKEN,
        ], server: self::SAME_ORIGIN);

        self::assertResponseStatusCodeSame(404);
    }
}
