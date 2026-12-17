<?php

namespace App\Twig;

use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

final class AdminImageExtension
{
    public function __construct(
        private readonly Packages $packages,
        #[Autowire('%kernel.project_dir%/assets/')]
        private readonly string $assetsDir,
    ) {
    }

    /**
     * AssetMapper versionne les noms de fichiers : le JavaScript ne peut pas
     * deviner l'URL d'une image, il la cherche dans cette table.
     *
     * @return array<string, string> Nom relatif à assets/admin/images => URL publique
     */
    #[AsTwigFunction('admin_images')]
    public function getImages(): array
    {
        $directory = $this->assetsDir.'admin/images/';
        $images = [];
        foreach ([...glob($directory.'*.*'), ...glob($directory.'flags/*.svg')] as $file) {
            $name = substr($file, \strlen($directory));
            $images[$name] = $this->packages->getUrl('admin/images/'.$name);
        }

        return $images;
    }
}
