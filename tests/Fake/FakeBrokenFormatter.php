<?php

declare(strict_types=1);

namespace BEAR\Dev;

use Koriym\SemanticLogger\Stree\NodeFormatterInterface;
use Koriym\SemanticLogger\Stree\RenderConfig;
use Koriym\SemanticLogger\Stree\TreeNode;
use LogicException;
use Override;

final class FakeBrokenFormatter implements NodeFormatterInterface
{
    #[Override]
    public function format(TreeNode $node, RenderConfig $config): string
    {
        throw new LogicException('broken formatter');
    }
}
