<?php

namespace Database\Factories;

use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdmissionDocument>
 */
class AdmissionDocumentFactory extends Factory
{
    protected $model = AdmissionDocument::class;

    public function definition(): array
    {
        return [
            'admission_application_id' => AdmissionApplication::factory(),
            'document_type' => 'birth_certificate',
            'original_name' => 'birth-certificate.pdf',
            'storage_path' => 'admissions/fixture/'.fake()->unique()->uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
        ];
    }
}
