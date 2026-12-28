<?php

namespace Hata\Security;

use Symfony\Component\Mailer\Exception\TransportException;

/**
 * The mail is paused and the letter could not be stored: neither sent nor held. A mail server's exception, so whoever is
 * ready for a dead one is ready for this. It says nothing of the letter, and has no previous one that could.
 */
final class LetterNotHeld extends TransportException {}
