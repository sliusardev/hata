<?php

namespace Hata\Content;

use Hata\Pages\Cluster;

/**
 * The Blocks cluster (`<admin>/blocks`, `admin.clusters.blocks`): Hata's own, one entry of the Content menu group and a
 * bar of two tabs, All blocks (`BlocksResource`, `<admin>/blocks/all`) and Positions (`BlockPositionsPage`,
 * `<admin>/blocks/positions`). Its address opens the first tab the user may open.
 */
final class BlocksCluster extends Cluster
{
    public function title(): string
    {
        return (string) __('hata::navigation.blocks');
    }

    public function navigationIcon(): string
    {
        return 'rectangle-group';
    }

    public function navigationGroup(): string
    {
        return 'content';
    }

    public function navigationSort(): int
    {
        return 800;
    }
}
