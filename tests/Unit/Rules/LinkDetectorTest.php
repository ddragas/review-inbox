<?php

declare(strict_types=1);

use App\Domain\Rules\LinkDetector;

it('finds a link', function (string $text): void {
    expect((new LinkDetector)->containsLink($text))->toBeTrue();
})->with([
    'http' => ['See http://tacotown.com/menu'],
    'https' => ['See https://tacotown.com'],
    'upper-case scheme, which the platform lets through' => ['See HTTPS://X.Y'],
    'www' => ['Visit www.tacotown.com'],
    'upper-case www, which the platform lets through' => ['visit WWW.Tacos'],
    'bare domain' => ['See example.com for more'],
    'domain at the start' => ['tacotown.com has the menu'],
    'domain before a full stop' => ['Order on tacotown.com.'],
    'domain in brackets' => ['Our site (tacotown.com) has it'],
    'country domain' => ['Visit taco-town.co.uk today'],
    'new style ending' => ['Order at tacotown.pizza'],
    'subdomain' => ['Go to order.tacotown.com'],
    'upper-case domain' => ['See TacoTown.COM'],
    'domain with a path' => ['tacotown.com/refund'],
]);

it('does not mistake ordinary writing for a link', function (string $text): void {
    expect((new LinkDetector)->containsLink($text))->toBeFalse();
})->with([
    'plain sentence' => ['Thank you for the kind words.'],
    'title and name' => ['Ask for Dr.Smith next time'],
    'price' => ['It costs 9.99 today'],
    'missing space after a full stop' => ['Thanks.See you soon'],
    'missing space before "it"' => ['Great.it was our pleasure'],
    'missing space before "no"' => ['ok.no problem'],
    'abbreviation' => ['For e.g.something like that'],
    'file names' => ['file.txt and readme.md'],
    'e-mail address, which the platform accepts' => ['Write to hello@taco-town.example please'],
    'e-mail address with a .com' => ['Write to marco@tacotown.com'],
    'spelled-out domain' => ['Find us at tacotown dot com'],
    'phone number' => ['Call 555-123-4567 anytime'],
    'time' => ['We open at 11.30 and close at 22.00'],
    'ellipsis' => ['Well... we are sorry'],
    'word containing www' => ['Awww, thank you'],
    'empty' => [''],
]);

it('returns the link it found, for the message to the person', function (): void {
    expect((new LinkDetector)->firstLink('Sorry! See www.tacotown.com for a refund'))->toBe('www.tacotown.com');
});
