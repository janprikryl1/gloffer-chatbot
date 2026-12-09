<?php

declare(strict_types=1);

namespace Comparyo\AiChat\Tools;

/** Invalid tool input or a refused call; the message goes back to the model as an error tool_result. */
final class ToolInputException extends \InvalidArgumentException
{
}
