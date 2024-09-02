<?php

namespace App\Http\Traits;

use Aws\S3\S3Client;
use Illuminate\Support\Facades\Log;

trait AwsS3
{
    public function getS3Client(): S3Client
    {
        $s3_config = [
            'version'     => '2006-03-01',
            'region'      => env('AWS_DEFAULT_REGION'),
            'endpoint'    => env('AWS_S3_ENDPOINT'),
            'credentials' => [
                'key'     => env('AWS_ACCESS_KEY_ID'),
                'secret'  => env('AWS_SECRET_ACCESS_KEY'),
            ],
            'use_path_style_endpoint' => true,
            'http' => ['verify' => false]
        ];

        return new S3Client($s3_config);
    }
}
