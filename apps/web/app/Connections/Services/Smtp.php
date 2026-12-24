<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\MessageService;
use App\Connections\SendFailed;
use App\Messages\Letter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class Smtp implements MessageService
{
    public function send(array $keys, Letter $letter): string
    {
        if ($letter->email === null) {
            throw new SendFailed('There is no email address.');
        }

        $port = (int) $keys['port'];

        if (! in_array($port, [465, 587], true)) {
            throw new SendFailed('Use port 465 or 587.');
        }

        self::mustBeOutside($keys['host']);
        $mailbox = new EsmtpTransport($keys['host'], $port, $port === 465);
        $mailbox->setUsername($keys['user'])->setPassword($keys['password']);
        $mailbox->setRequireTls(true);
        $stream = $mailbox->getStream();
        $stream instanceof SocketStream && $stream->setTimeout(8);

        try {
            $sent = $mailbox->send((new Email)->from(new Address($keys['from'], $letter->sender))->to($letter->email)->subject($letter->sender)->text($letter->text()));
        } catch (TransportExceptionInterface) {
            throw new SendFailed('The mailbox refused it. Check server, port, user name and password.');
        }

        return (string) $sent?->getMessageId();
    }

    /** A centre types the server itself, so it must never lead into our own network. */
    public static function mustBeOutside(string $host): void
    {
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host) === 1 ? (gethostbynamel($host) ?: []) : []);

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new SendFailed('This server cannot be used.');
            }
        }

        if ($addresses === []) {
            throw new SendFailed('This server does not exist. Check the name.');
        }
    }
}
