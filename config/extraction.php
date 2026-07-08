<?php

return [

    'ollama_url' => rtrim(env('OLLAMA_URL', 'http://host.docker.internal:11434'), '/'),

    'ollama_model' => env('OLLAMA_MODEL', 'llama3.2'),

    'tesseract_langs' => env('TESSERACT_LANGS', 'eng+pol'),

];
