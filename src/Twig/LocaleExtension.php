<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class LocaleExtension extends AbstractExtension
{
    public function __construct(private TranslatorInterface $translator) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('client_messages', $this->clientMessages(...))];
    }

    public function clientMessages(): array
    {
        $messages = ['Saved to your selection.', 'Removed from your selection.', 'Your selection is full. Remove a frame first.', 'Could not save. Check your connection or refresh the page.', 'Saved to your selection', 'Save to my selection', 'Remove this frame from your selection', 'Save this frame to your selection', 'Preparing the 3D fitting room…', 'Move naturally. The 3D frame follows your face.', 'The fitting room could not start. Check camera permissions and try again.', 'Camera paused. Start again when you are ready.'];
        return array_combine($messages, array_map($this->translator->trans(...), $messages));
    }
}
