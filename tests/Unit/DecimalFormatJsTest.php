<?php

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

it('lolos tes JavaScript untuk format angka Indonesia di kolom isian', function () {
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        $this->markTestSkipped('Node.js tidak tersedia.');
    }

    $process = new Process([$node, '--test', 'tests/js/decimal-format.test.mjs'], base_path());
    $process->run();

    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());
});
