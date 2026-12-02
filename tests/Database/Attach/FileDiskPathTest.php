<?php

use October\Rain\Database\Attach\File;

class FileDiskPathTest extends TestCase
{
    public function testFileNameStaysInsidePartition()
    {
        $file = new File;
        $file->disk_name = '649f62b535b99027965276.jpg';

        $partition = 'public/649/f62/b53/';

        $this->assertEquals($partition.'649f62b535b99027965276.jpg', $file->getDiskPath());
        $this->assertEquals($partition.'thumb_1_100_100_auto.jpg', $file->getDiskPath('thumb_1_100_100_auto.jpg'));
        $this->assertEquals($partition.'.env', $file->getDiskPath('../../../../../../../.env'));
        $this->assertEquals($partition.'passwd', $file->getDiskPath('/etc/passwd'));
    }
}
