<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

/** Ein anderer Migrationslauf hält die Sperre (Spec 010, research.md R3). */
final class MigrationLocked extends \RuntimeException
{
}
