<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductTourController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        return response()->file(resource_path('product-tour.mp4'), ['Content-Type' => 'video/mp4']);
    }
}
