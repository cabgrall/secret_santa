<?php

declare(strict_types=1);

/*!
 * SPDX-FileCopyrightText: 2026 Ferdinand Thiessen <opensource@fthiessen.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SecretSanta\Service;

use OCA\SecretSanta\Db\SecretSantaList;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use OCP\Util;
use RuntimeException;

/**
 * Sends the participants the partner they give a gift to
 */
final class NotificationService {

	/** Placeholder of the name of the participant in the subject and text of the email */
	public const string PLACEHOLDER_NAME = '{name}';
	/** Placeholder of the name of the partner in the text of the email, not allowed in the subject as subjects are often logged */
	public const string PLACEHOLDER_PARTNER = '{partner}';

	/** @psalm-suppress PossiblyUnusedMethod Created by the DI container */
	public function __construct(
		private \OCP\IURLGenerator $urlGenerator,
		private IL10N $l10n,
		private IMailer $mailer,
		private IUserManager $userManager,
	) {
	}

	/**
	 * Send the email of the list to the giver, telling them the receiver of their gift.
	 *
	 * The email is sent from the default address of the instance with the sender name of the list,
	 * replies go to the owner of the list if they have an email address.
	 *
	 * @param bool $sentElsewhere If the email was sent to a different address of the giver before
	 * @throws RuntimeException If the email could not be sent
	 */
	public function send(SecretSantaList $list, Recipient $giver, #[\SensitiveParameter] Recipient $receiver, bool $sentElsewhere = false): void {
		$placeholders = [
			self::PLACEHOLDER_NAME => $giver->displayName,
			self::PLACEHOLDER_PARTNER => $receiver->displayName,
		];
		$subject = str_replace(self::PLACEHOLDER_NAME, $giver->displayName, $list->getMailSubject());
		$body = strtr($list->getMailBody(), $placeholders);

		$template = $this->mailer->createEMailTemplate('secret_santa.Draw', [
			'list' => $list->getName(),
		]);
		$template->setSubject($subject);
		$template->addHeader();
		$template->addHeading($subject);
		$paragraphs = preg_split('/\R\s*\R/', trim($body)) ?: [];
		foreach ($paragraphs as $paragraph) {
			$template->addBodyText(nl2br(htmlspecialchars($paragraph), false), $paragraph);
		}
		if ($sentElsewhere) {
			$template->addBodyText($this->l10n->t('This email was sent to a different email address before. If you do not know why, contact the organizer of the Secret Santa.'));
		}

		if ($giver->link !== null) {
			$template->addBodyButton($this->l10n->t('My letter and chats'), $giver->link);
		}

		$this->sendTemplate($list, $giver, $template);
	}

	/**
	 * Tell a participant that their email is sent to a different address, without the partner and the new address.
	 *
	 * @param Recipient $previous The participant with the address their email was sent to before
	 * @param string $actorId The user who sends the email to the different address
	 * @throws RuntimeException If the email could not be sent
	 */
	public function sendAddressChangeNotice(SecretSantaList $list, Recipient $previous, string $actorId): void {
		$subject = $this->l10n->t('Your Secret Santa email is sent to a different address');
		$template = $this->mailer->createEMailTemplate('secret_santa.AddressChange', [
			'list' => $list->getName(),
		]);
		$template->setSubject($subject);
		$template->addHeader();
		$template->addHeading($subject);
		$template->addBodyText($this->l10n->t('%1$s is sending your email of the Secret Santa "%2$s", which tells you whom you give a gift to, to a different email address.', [
			$this->userManager->getDisplayName($actorId) ?? $actorId,
			$list->getName(),
		]));
		$template->addBodyText($this->l10n->t('If you do not know why, contact the organizer of the Secret Santa.'));

		$this->sendTemplate($list, $previous, $template);
	}

	/**
	 * Send an email of the list to a participant.
	 *
	 * The email is sent from the default address of the instance with the sender name of the list,
	 * replies go to the owner of the list if they have an email address.
	 *
	 * @throws RuntimeException If the email could not be sent
	 */
	/** Notify about a letter or message in the language of the recipient, without ever naming the santa */
	public function sendMessageNotice(SecretSantaList $list, Recipient $to, string $kind, ?string $userId): void {
		$factory = \OCP\Server::get(\OCP\L10N\IFactory::class);
		$user = $userId === null ? null : \OCP\Server::get(\OCP\IUserManager::class)->get($userId);
		$l = $factory->get('secret_santa', $user === null ? null : $factory->getUserLanguage($user));
		$subject = match ($kind) {
			'letter' => $l->t('A letter to your Secret Santa was written or changed'),
			'santa' => $l->t('Your Secret Santa wrote to you'),
			default => $l->t('New message for you as Secret Santa'),
		};
		$template = $this->mailer->createEMailTemplate('secret_santa.Message');
		$template->setSubject($subject . ' (' . $list->getName() . ')');
		$template->addHeader();
		$template->addHeading($subject);
		$template->addBodyButton($l->t('Read in Nextcloud'), $to->link ?? $this->urlGenerator->linkToRouteAbsolute('secret_santa.page.exchange'));
		$template->addFooter();
		$message = $this->mailer->createMessage();
		$message->setFrom([Util::getDefaultEmailAddress('noreply') => 'Secret Santa']);
		$message->setTo([$to->email => $to->displayName]);
		$message->useTemplate($template);
		if ($this->mailer->send($message) !== []) {
			throw new RuntimeException('The email could not be delivered.');
		}
	}

	private function sendTemplate(SecretSantaList $list, Recipient $to, IEMailTemplate $template): void {
		$ownerId = $list->getOwner();
		$owner = $ownerId === null ? null : $this->userManager->get($ownerId);
		// TRANSLATORS Sender of the emails of lists whose organizer was deleted
		$ownerName = $owner?->getDisplayName() ?? $ownerId ?? $this->l10n->t('Secret Santa');
		$ownerEmail = $owner?->getEMailAddress() ?? '';
		$message = $this->mailer->createMessage();
		$message->setFrom([Util::getDefaultEmailAddress('noreply') => $list->getSenderName() ?? $ownerName]);
		if ($ownerEmail !== '') {
			$message->setReplyTo([$ownerEmail => $ownerName]);
			// The default footer asks not to reply
			$template->addFooter(htmlspecialchars($this->l10n->t('Replies to this email are sent to the organizer of the Secret Santa.'), ENT_NOQUOTES));
		} else {
			$template->addFooter();
		}
		$message->setTo([$to->email => $to->displayName]);
		$message->useTemplate($template);

		try {
			$failed = $this->mailer->send($message);
		} catch (\Exception $error) {
			throw new RuntimeException('The email could not be sent.', previous: $error);
		}
		if ($failed !== []) {
			throw new RuntimeException('The email could not be delivered.');
		}
	}
}
