<?php

namespace Tests\\Unit\\Console\\Commands;

use Illuminate\\Console\\Command;
use Symfony\\Component\\Console\\Output\\BufferedOutput;
use Tests\\TestCase;

/** Exercises RunsComposer with real local processes, without process mocks. */
class RunsComposerTest extends TestCase
{
    public function test_runs_command_in_the_requested_working_directory_and_streams_output(): void
    {
        $directory = sys_get_temp_dir() . '/fleetbase-runs-composer-' . bin2hex(random_bytes(6));
        mkdir($directory);

        try {
            $command = new class extends Command {
                use \\App\\Console\\Commands\\Concerns\\RunsComposer;

                protected $signature = 'test:runs-composer';

                public function executeComposer(string $cwd, array $arguments)
                {
                    return $this->runComposer($cwd, $arguments);
                }
            };
            $output = new BufferedOutput();
            $command->setOutput($output);

            $result = $command->executeComposer($directory, [
                PHP_BINARY,
                '-r',
                'echo getcwd() . PHP_EOL; fwrite(STDERR, "stderr-output");',
            ]);

            $this->assertTrue($result->successful());
            $this->assertStringContainsString($directory, $result->output());
            $this->assertStringContainsString('stderr-output', $result->errorOutput());
            $consoleOutput = $output->fetch();
            $this->assertStringContainsString($directory, $consoleOutput);
            $this->assertStringContainsString('stderr-output', $consoleOutput);
        } finally {
            rmdir($directory);
        }
    }

    public function test_process_result_reports_a_non_zero_exit_code(): void
    {
        $command = new class extends Command {
            use \\App\\Console\\Commands\\Concerns\\RunsComposer;

            protected $signature = 'test:runs-composer-failure';

            public function executeComposer(string $cwd, array $arguments)
            {
                return $this->runComposer($cwd, $arguments);
            }
        };
        $command->setOutput(new BufferedOutput());

        $result = $command->executeComposer(sys_get_temp_dir(), [
            PHP_BINARY,
            '-r',
            'fwrite(STDERR, "failed"); exit(7);',
        ]);

        $this->assertFalse($result->successful());
        $this->assertSame(7, $result->exitCode());
        $this->assertStringContainsString('failed', $result->errorOutput());
    }

    public function test_output_callback_writes_stream_content_to_the_command_output(): void
    {
        $command = new class extends Command {
            use \\App\\Console\\Commands\\Concerns\\RunsComposer;

            protected $signature = 'test:runs-composer-output';

            public function relay(string $type, string $output): void
            {
                $this->relayOutput($type, $output);
            }
        };

        $output = new BufferedOutput();
        $command->setOutput($output);
        $command->relay('out', 'stdout');
        $command->relay('err', 'stderr');

        $this->assertSame('stdoutstderr', $output->fetch());
    }
}
