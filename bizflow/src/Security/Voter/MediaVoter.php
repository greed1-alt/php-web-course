<?php

/*
 * Что это: Права на изображения (ЛР 9).
 * Что делает: Смотреть — ROLE_SALES; удалять — администратор или руководитель, который сам загрузил файл.
 */

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Media;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * | Право  | Кому                                                              |
 * |--------|-------------------------------------------------------------------|
 * | VIEW   | ROLE_SALES и выше                                                 |
 * | DELETE | ROLE_ADMIN — любое; ROLE_MANAGER — только загруженное им самим   |
 *
 * @extends Voter<string, Media>
 */
final class MediaVoter extends Voter
{
    public const string VIEW = 'MEDIA_VIEW';
    public const string DELETE = 'MEDIA_DELETE';

    public function __construct(private readonly AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::DELETE], true) && $subject instanceof Media;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$user->isActive()) {
            return false;
        }
        if ($this->decisions->decide($token, [User::ROLE_ADMIN])) {
            return true;
        }

        /** @var Media $media */
        $media = $subject;

        return match ($attribute) {
            self::VIEW => $this->decisions->decide($token, [User::ROLE_SALES]),
            self::DELETE => $this->decisions->decide($token, [User::ROLE_MANAGER]) && $media->getUploadedBy() === $user,
            default => false,
        };
    }
}
