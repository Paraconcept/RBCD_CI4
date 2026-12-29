<?php

namespace App\Libraries;

class CalendarEvent
{
    private const CLUB_ADDRESS = 'RBC Disonais, Chalet de Bonvoisin, Av. Reine Élisabeth 46B, 4820 Dison';
    private const MATCH_HOURS  = 3;

    private function __construct(
        private string $uid,
        private string $title,
        private \DateTimeImmutable $start,
        private \DateTimeImmutable $end,
        private string $location,
        private string $description,
    ) {
    }

    public static function arbitrage(object $encounter, int $memberId): self
    {
        return self::match('arbitrage', 'Arbitrage', $encounter, $memberId);
    }

    public static function marqueur(object $encounter, int $memberId): self
    {
        return self::match('marqueur', 'Marqueur', $encounter, $memberId);
    }

    /** Null quand le créneau n'a pas d'horaire d'ouverture (samedi soir, lundi et jeudi en journée). */
    public static function bar(string $date, string $period, int $memberId): ?self
    {
        $hours = self::barHours($date, $period);
        if (!$hours) {
            return null;
        }

        return new self(
            "bar-{$date}-{$period}-{$memberId}@rbcd.be",
            'Bar — RBC Disonais',
            self::at($date, $hours[0]),
            self::at($date, $hours[1]),
            self::CLUB_ADDRESS,
            'Permanence au bar',
        );
    }

    /** Le dimanche, le club ferme le soir : le second créneau (« soir » en base) est celui de l'après-midi. */
    public static function barPeriodName(string $date, string $period): string
    {
        $isSunday = (new \DateTime($date))->format('N') === '7';

        if ($period === 'soir') {
            return $isSunday ? 'après-midi' : 'soirée';
        }

        return $isSunday ? 'matin' : 'après-midi';
    }

    /** @return array{0:string,1:string}|null */
    public static function barHours(string $date, string $period): ?array
    {
        $day = (int) (new \DateTime($date))->format('N');

        if ($period === 'soir') {
            return match (true) {
                $day <= 5  => ['19:30', '23:00'],
                $day === 7 => ['14:00', '18:00'],
                default    => null,
            };
        }

        return match ($day) {
            2, 3, 5, 6 => ['14:00', '18:00'],
            7       => ['10:00', '13:00'],
            default => null,
        };
    }

    private static function match(string $kind, string $label, object $encounter, int $memberId): self
    {
        $start = self::at($encounter->match_date, $encounter->match_time);

        return new self(
            "{$kind}-{$encounter->id}-{$memberId}@rbcd.be",
            "{$label} — RBC Disonais",
            $start,
            $start->modify('+' . self::MATCH_HOURS . ' hours'),
            $encounter->is_home ? self::CLUB_ADDRESS : (string) $encounter->venue,
            (string) ($encounter->competition ?? ''),
        );
    }

    private static function at(string $date, string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable("{$date} {$time}", new \DateTimeZone('Europe/Brussels'));
    }

    private static function utc(\DateTimeInterface $date): string
    {
        return gmdate('Ymd\THis\Z', $date->getTimestamp());
    }

    public function googleUrl(): string
    {
        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action'   => 'TEMPLATE',
            'text'     => $this->title,
            'dates'    => self::utc($this->start) . '/' . self::utc($this->end),
            'details'  => $this->description,
            'location' => $this->location,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function ics(): string
    {
        $escape = static fn (string $text): string => str_replace(
            ['\\', ';', ',', "\r\n", "\n"],
            ['\\\\', '\;', '\,', '\n', '\n'],
            $text
        );

        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//RBC Disonais//Tableau//FR',
            'BEGIN:VEVENT',
            'UID:' . $this->uid,
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . self::utc($this->start),
            'DTEND:' . self::utc($this->end),
            'SUMMARY:' . $escape($this->title),
            'LOCATION:' . $escape($this->location),
            'DESCRIPTION:' . $escape($this->description),
            'END:VEVENT',
            'END:VCALENDAR',
        ]) . "\r\n";
    }
}
