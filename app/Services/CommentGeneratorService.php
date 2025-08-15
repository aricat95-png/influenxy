<?php

namespace App\Services;

/**
 * Comment Generator Service
 * 
 * Generates natural, contextual comments for Instagram posts
 * Uses content analysis and predefined templates to create realistic comments
 */
class CommentGeneratorService
{
    private LoggerService $logger;
    private array $commentTemplates;
    private array $emojis;
    private array $slangVariations;

    public function __construct()
    {
        $this->logger = LoggerService::getInstance();
        $this->initializeTemplates();
        $this->initializeEmojis();
        $this->initializeSlangVariations();
    }

    /**
     * Generate contextual comment based on post content
     */
    public function generateComment(array $post, array $commenterProfile): string
    {
        try {
            // Analyze post content
            $contentAnalysis = $this->analyzePostContent($post);
            
            // Select appropriate template category
            $category = $this->selectCommentCategory($contentAnalysis, $commenterProfile);
            
            // Generate base comment
            $baseComment = $this->generateBaseComment($category, $contentAnalysis);
            
            // Add personality and variations
            $comment = $this->addPersonality($baseComment, $commenterProfile);
            
            // Add emojis contextually
            $comment = $this->addContextualEmojis($comment, $contentAnalysis);
            
            // Apply slang/variations
            $comment = $this->applySlangVariations($comment, $commenterProfile);
            
            $this->logger->info('Generated contextual comment', [
                'post_id' => $post['id'] ?? 'unknown',
                'category' => $category,
                'comment_length' => strlen($comment)
            ]);
            
            return $comment;
            
        } catch (\Exception $e) {
            $this->logger->error('Comment generation failed: ' . $e->getMessage());
            return $this->getFallbackComment();
        }
    }

    /**
     * Analyze post content to understand context
     */
    private function analyzePostContent(array $post): array
    {
        $caption = strtolower($post['caption'] ?? '');
        $mediaType = $post['media_type'] ?? 'image';
        
        $analysis = [
            'media_type' => $mediaType,
            'topics' => [],
            'mood' => 'neutral',
            'hashtags' => [],
            'mentions' => [],
            'time_indicators' => [],
            'location_indicators' => []
        ];
        
        // Extract hashtags
        preg_match_all('/#(\w+)/', $caption, $hashtags);
        $analysis['hashtags'] = $hashtags[1] ?? [];
        
        // Extract mentions
        preg_match_all('/@(\w+)/', $caption, $mentions);
        $analysis['mentions'] = $mentions[1] ?? [];
        
        // Detect topics (bilingual: Spanish + English)
        $topicKeywords = [
            'fitness' => [
                // Spanish
                'entreno', 'entrenar', 'gym', 'gimnasio', 'fitness', 'ejercicio', 'rutina', 'músculo', 'cardio', 'correr', 'yoga', 'pesas', 'workout', 'fuerza', 'resistencia', 'abdomen', 'piernas', 'brazos', 'crossfit', 'running', 'maratón', 'spinning', 'pilates', 'stretching', 'flexibilidad', 'entrenamiento', 'deportes', 'atleta', 'fit', 'healthy', 'salud', 'proteína', 'suplemento', 'masa', 'grasa', 'definir',
                // English
                'workout', 'gym', 'fitness', 'training', 'exercise', 'muscle', 'cardio', 'running', 'yoga', 'weights', 'strength', 'endurance', 'abs', 'legs', 'arms', 'crossfit', 'marathon', 'spinning', 'pilates', 'flexibility', 'athlete', 'healthy', 'protein', 'supplement'
            ],
            'food' => [
                // Spanish
                'comida', 'receta', 'cocinar', 'cocinando', 'delicioso', 'rico', 'sabroso', 'comer', 'cena', 'almuerzo', 'desayuno', 'chef', 'cocina', 'plato', 'ingrediente', 'sabor', 'dulce', 'salado', 'postre', 'bebida', 'vino', 'café', 'té', 'restaurant', 'restaurante', 'food', 'brunch', 'snack', 'aperitivo', 'gourmet', 'vegano', 'vegetariano', 'keto', 'dieta', 'healthy', 'orgánico', 'casero', 'homemade',
                // English  
                'food', 'recipe', 'cooking', 'delicious', 'yummy', 'tasty', 'taste', 'eat', 'dinner', 'lunch', 'breakfast', 'chef', 'kitchen', 'dish', 'ingredient', 'flavor', 'sweet', 'savory', 'dessert', 'drink', 'wine', 'coffee', 'tea', 'restaurant', 'brunch', 'snack', 'gourmet', 'vegan', 'vegetarian', 'organic', 'homemade'
            ],
            'travel' => [
                // Spanish
                'viaje', 'viajar', 'viajando', 'vacaciones', 'aventura', 'explorar', 'playa', 'montaña', 'ciudad', 'sunset', 'amanecer', 'atardecer', 'destino', 'turismo', 'hotel', 'avión', 'vuelo', 'maleta', 'equipaje', 'passport', 'pasaporte', 'mapa', 'ruta', 'excursión', 'tour', 'mochilero', 'backpacker', 'roadtrip', 'crucero', 'isla', 'museo', 'cultura', 'paisaje', 'naturaleza', 'selfie', 'foto', 'recuerdo',
                // English
                'travel', 'traveling', 'vacation', 'trip', 'adventure', 'explore', 'beach', 'mountain', 'city', 'sunset', 'sunrise', 'destination', 'tourism', 'hotel', 'plane', 'flight', 'luggage', 'passport', 'map', 'route', 'excursion', 'tour', 'backpacker', 'roadtrip', 'cruise', 'island', 'museum', 'culture', 'landscape', 'nature', 'selfie', 'photo', 'memory'
            ],
            'fashion' => [
                // Spanish
                'outfit', 'look', 'estilo', 'moda', 'fashion', 'vestido', 'zapatos', 'accesorio', 'tendencia', 'ropa', 'usar', 'llevando', 'puesto', 'blusa', 'pantalón', 'falda', 'jeans', 'tacones', 'bolsa', 'cartera', 'collar', 'aretes', 'pulsera', 'anillo', 'reloj', 'gafas', 'sombrero', 'chaqueta', 'abrigo', 'suéter', 'camiseta', 'short', 'bikini', 'traje', 'casual', 'elegante', 'formal', 'trendy', 'vintage', 'boho', 'street style', 'designer', 'marca', 'shopping', 'compras',
                // English
                'outfit', 'style', 'fashion', 'dress', 'shoes', 'accessory', 'trend', 'look', 'wearing', 'clothes', 'blouse', 'pants', 'skirt', 'jeans', 'heels', 'bag', 'purse', 'necklace', 'earrings', 'bracelet', 'ring', 'watch', 'sunglasses', 'hat', 'jacket', 'coat', 'sweater', 'shirt', 'shorts', 'bikini', 'suit', 'casual', 'elegant', 'formal', 'trendy', 'vintage', 'boho', 'designer', 'brand', 'shopping'
            ],
            'beauty' => [
                // Spanish
                'maquillaje', 'makeup', 'skincare', 'cuidado', 'piel', 'belleza', 'beauty', 'cabello', 'pelo', 'hair', 'labial', 'lipstick', 'base', 'foundation', 'brillo', 'glow', 'rutina', 'producto', 'crema', 'serum', 'máscara', 'pestañas', 'cejas', 'rubor', 'blush', 'contorno', 'contour', 'highlight', 'iluminador', 'sombra', 'eyeshadow', 'delineador', 'eyeliner', 'primer', 'setting spray', 'polvo', 'powder', 'limpiador', 'cleanser', 'tónico', 'toner', 'hidratante', 'moisturizer', 'protector solar', 'sunscreen', 'spa', 'facial', 'mascarilla', 'exfoliante', 'anti-aging', 'retinol', 'vitamina c', 'ácido', 'hyaluronic', 'hialurónico',
                // English
                'makeup', 'skincare', 'beauty', 'hair', 'lipstick', 'foundation', 'glow', 'skin', 'routine', 'product', 'cream', 'serum', 'mascara', 'eyelashes', 'eyebrows', 'blush', 'contour', 'highlight', 'eyeshadow', 'eyeliner', 'primer', 'powder', 'cleanser', 'toner', 'moisturizer', 'sunscreen', 'spa', 'facial', 'mask', 'exfoliant', 'retinol', 'vitamin c', 'acid', 'hyaluronic'
            ],
            'tech' => [
                // Spanish
                'tecnología', 'tech', 'gadget', 'dispositivo', 'teléfono', 'celular', 'móvil', 'phone', 'computadora', 'laptop', 'tablet', 'app', 'aplicación', 'software', 'programa', 'digital', 'innovación', 'internet', 'wifi', 'bluetooth', 'carga', 'batería', 'pantalla', 'cámara', 'review', 'reseña', 'unboxing', 'setup', 'configuración', 'actualización', 'update', 'ios', 'android', 'iphone', 'samsung', 'apple', 'google', 'gaming', 'videojuegos', 'streaming', 'youtube', 'tiktok', 'instagram', 'facebook', 'whatsapp', 'telegram', 'netflix', 'spotify', 'podcast', 'influencer', 'content creator', 'youtuber', 'tiktoker',
                // English
                'tech', 'technology', 'gadget', 'device', 'phone', 'computer', 'laptop', 'tablet', 'app', 'application', 'software', 'program', 'digital', 'innovation', 'internet', 'wifi', 'bluetooth', 'charging', 'battery', 'screen', 'camera', 'review', 'unboxing', 'setup', 'configuration', 'update', 'gaming', 'videogames', 'streaming', 'podcast', 'influencer', 'youtuber', 'tiktoker'
            ],
            'lifestyle' => [
                // Spanish
                'vida', 'life', 'día', 'day', 'mañana', 'morning', 'tarde', 'afternoon', 'noche', 'evening', 'night', 'casa', 'home', 'hogar', 'familia', 'family', 'amigos', 'friends', 'amor', 'love', 'feliz', 'happy', 'alegre', 'contento', 'sonrisa', 'smile', 'momento', 'moment', 'tiempo', 'time', 'relajar', 'relax', 'descanso', 'rest', 'paz', 'peace', 'tranquilo', 'calm', 'grateful', 'agradecido', 'blessed', 'bendecido', 'inspiración', 'inspiration', 'motivación', 'motivation', 'mindfulness', 'meditation', 'meditación', 'yoga', 'bienestar', 'wellness', 'self care', 'autocuidado', 'positivo', 'positive', 'energy', 'energía', 'vibe', 'vibra', 'aesthetic', 'estética', 'mood', 'estado', 'ánimo', 'domingo', 'sunday', 'weekend', 'fin de semana', 'coffee', 'café', 'tea', 'té', 'libro', 'book', 'música', 'music', 'arte', 'art', 'naturaleza', 'nature', 'plantas', 'plants', 'flores', 'flowers', 'mascota', 'pet', 'perro', 'dog', 'gato', 'cat',
                // English
                'life', 'day', 'morning', 'afternoon', 'evening', 'night', 'home', 'family', 'friends', 'love', 'happy', 'smile', 'moment', 'time', 'relax', 'rest', 'peace', 'calm', 'grateful', 'blessed', 'inspiration', 'motivation', 'mindfulness', 'meditation', 'yoga', 'wellness', 'positive', 'energy', 'vibe', 'aesthetic', 'mood', 'sunday', 'weekend', 'coffee', 'tea', 'book', 'music', 'art', 'nature', 'plants', 'flowers', 'pet', 'dog', 'cat'
            ]
        ];
        
        foreach ($topicKeywords as $topic => $keywords) {
            foreach ($keywords as $keyword) {
                if (strpos($caption, $keyword) !== false) {
                    $analysis['topics'][] = $topic;
                    break;
                }
            }
        }
        
        // Detect mood (bilingual: Spanish + English)
        $positiveWords = [
            // Spanish
            'increíble', 'genial', 'fantástico', 'maravilloso', 'hermoso', 'perfecto', 'amor', 'amo', 'feliz', 'emocionado', 'emocionada', 'contento', 'contenta', 'alegre', 'excelente', 'brutal', 'espectacular', 'divino', 'precioso', 'lindo', 'bello', 'encanta', 'fascinante', 'impresionante', 'magnífico', 'estupendo', 'fabuloso', 'extraordinario', 'sensacional', 'formidable', 'cool', 'chévere', 'padrísimo', 'genial', 'súper', 'best', 'mejor', 'top', 'fire', 'lit', 'sick', 'dope', 'goals', 'blessed', 'bendecido', 'grateful', 'agradecido', 'proud', 'orgulloso', 'orgullosa', 'excited', 'thrilled', 'pumped', 'stoked', 'hyped', 'obsessed', 'obsesionado', 'obsesionada', 'inspired', 'inspirado', 'inspirada', 'motivated', 'motivado', 'motivada',
            // English
            'amazing', 'awesome', 'great', 'fantastic', 'wonderful', 'beautiful', 'perfect', 'love', 'happy', 'excited', 'excellent', 'brilliant', 'stunning', 'gorgeous', 'lovely', 'incredible', 'fabulous', 'extraordinary', 'sensational', 'magnificent', 'marvelous', 'superb', 'outstanding', 'remarkable', 'impressive', 'cool', 'super', 'best', 'top', 'fire', 'lit', 'sick', 'dope', 'goals', 'blessed', 'grateful', 'proud', 'thrilled', 'pumped', 'stoked', 'hyped', 'obsessed', 'inspired', 'motivated'
        ];
        $negativeWords = [
            // Spanish
            'cansado', 'cansada', 'difícil', 'duro', 'dura', 'complicado', 'complicada', 'desafiante', 'tough', 'estresado', 'estresada', 'agotado', 'agotada', 'exhausto', 'exhausta', 'triste', 'deprimido', 'deprimida', 'decepcionado', 'decepcionada', 'frustrado', 'frustrada', 'enojado', 'enojada', 'molesto', 'molesta', 'irritado', 'irritada', 'preocupado', 'preocupada', 'nervioso', 'nerviosa', 'ansioso', 'ansiosa', 'confused', 'confundido', 'confundida', 'lost', 'perdido', 'perdida', 'overwhelmed', 'abrumado', 'abrumada', 'struggle', 'lucha', 'luchando', 'problema', 'issue', 'fail', 'falla', 'error', 'mistake', 'mal', 'malo', 'mala', 'terrible', 'awful', 'horrible',
            // English
            'tired', 'difficult', 'hard', 'challenging', 'tough', 'stressed', 'exhausted', 'sad', 'depressed', 'disappointed', 'frustrated', 'angry', 'annoyed', 'irritated', 'worried', 'nervous', 'anxious', 'confused', 'lost', 'overwhelmed', 'struggle', 'struggling', 'problem', 'issue', 'fail', 'failed', 'failure', 'error', 'mistake', 'bad', 'terrible', 'awful', 'horrible'
        ];
        
        $positiveCount = 0;
        $negativeCount = 0;
        
        foreach ($positiveWords as $word) {
            if (strpos($caption, $word) !== false) $positiveCount++;
        }
        
        foreach ($negativeWords as $word) {
            if (strpos($caption, $word) !== false) $negativeCount++;
        }
        
        if ($positiveCount > $negativeCount) {
            $analysis['mood'] = 'positive';
        } elseif ($negativeCount > $positiveCount) {
            $analysis['mood'] = 'negative';
        }
        
        // Detect time indicators (bilingual: Spanish + English)
        $timeWords = [
            // Spanish
            'mañana', 'morning', 'tarde', 'afternoon', 'noche', 'evening', 'night', 'hoy', 'today', 'ayer', 'yesterday', 'fin de semana', 'weekend', 'domingo', 'sunday', 'lunes', 'monday', 'martes', 'tuesday', 'miércoles', 'wednesday', 'jueves', 'thursday', 'viernes', 'friday', 'sábado', 'saturday', 'día', 'day', 'días', 'days', 'semana', 'week', 'mes', 'month', 'año', 'year', 'temprano', 'early', 'madrugada', 'dawn', 'amanecer', 'sunrise', 'atardecer', 'sunset', 'mediodía', 'noon', 'medianoche', 'midnight',
            // English
            'morning', 'afternoon', 'evening', 'night', 'today', 'yesterday', 'weekend', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'day', 'days', 'week', 'month', 'year', 'early', 'dawn', 'sunrise', 'sunset', 'noon', 'midnight'
        ];
        foreach ($timeWords as $timeWord) {
            if (strpos($caption, $timeWord) !== false) {
                $analysis['time_indicators'][] = $timeWord;
            }
        }
        
        return $analysis;
    }

    /**
     * Select appropriate comment category
     */
    private function selectCommentCategory(array $analysis, array $commenterProfile): string
    {
        // If topics match commenter's interests, use specific category
        if (!empty($analysis['topics'])) {
            $commenterInterests = $this->getCommenterInterests($commenterProfile);
            
            foreach ($analysis['topics'] as $topic) {
                if (in_array($topic, $commenterInterests)) {
                    return $topic;
                }
            }
            
            // Use first detected topic
            return $analysis['topics'][0];
        }
        
        // Fallback to general categories
        $generalCategories = ['supportive', 'appreciative', 'curious', 'engaging'];
        return $generalCategories[array_rand($generalCategories)];
    }

    /**
     * Get commenter interests based on their profile
     */
    private function getCommenterInterests(array $profile): array
    {
        $bio = strtolower($profile['bio'] ?? '');
        $interests = [];
        
        // Analyze bio for interests
        $interestKeywords = [
            'fitness' => ['fitness', 'gym', 'workout', 'health', 'training'],
            'food' => ['food', 'cooking', 'chef', 'recipe', 'foodie'],
            'travel' => ['travel', 'adventure', 'explore', 'wanderlust'],
            'fashion' => ['fashion', 'style', 'outfit', 'designer'],
            'beauty' => ['beauty', 'makeup', 'skincare', 'cosmetics'],
            'tech' => ['tech', 'technology', 'developer', 'coding'],
            'lifestyle' => ['lifestyle', 'blogger', 'influencer'],
            'business' => ['entrepreneur', 'business', 'ceo', 'founder']
        ];
        
        foreach ($interestKeywords as $interest => $keywords) {
            foreach ($keywords as $keyword) {
                if (strpos($bio, $keyword) !== false) {
                    $interests[] = $interest;
                    break;
                }
            }
        }
        
        return array_unique($interests);
    }

    /**
     * Generate base comment from templates
     */
    private function generateBaseComment(string $category, array $analysis): string
    {
        $templates = $this->commentTemplates[$category] ?? $this->commentTemplates['general'];
        
        // Filter templates by mood if possible
        if (isset($templates[$analysis['mood']])) {
            $moodTemplates = $templates[$analysis['mood']];
        } else {
            $moodTemplates = $templates['neutral'] ?? $templates;
        }
        
        // Select random template
        $template = $moodTemplates[array_rand($moodTemplates)];
        
        // Replace placeholders with contextual content
        $template = $this->replacePlaceholders($template, $analysis);
        
        return $template;
    }

    /**
     * Replace template placeholders with contextual content
     */
    private function replacePlaceholders(string $template, array $analysis): string
    {
        $replacements = [
            '{time}' => $this->getTimeReference($analysis),
            '{topic}' => $this->getTopicReference($analysis),
            '{mood_word}' => $this->getMoodWord($analysis['mood']),
            '{question}' => $this->generateQuestion($analysis),
            '{compliment}' => $this->getRandomCompliment()
        ];
        
        foreach ($replacements as $placeholder => $replacement) {
            $template = str_replace($placeholder, $replacement, $template);
        }
        
        return $template;
    }

    /**
     * Add personality based on commenter profile
     */
    private function addPersonality(string $comment, array $profile): string
    {
        $followerCount = $profile['followers_count'] ?? 0;
        
        // Adjust formality based on follower count
        if ($followerCount > 50000) {
            // More professional/formal
            $comment = $this->makeMoreFormal($comment);
        } elseif ($followerCount < 5000) {
            // More casual/friendly
            $comment = $this->makeMoreCasual($comment);
        }
        
        return $comment;
    }

    /**
     * Add contextual emojis
     */
    private function addContextualEmojis(string $comment, array $analysis): string
    {
        if (empty($analysis['topics'])) {
            return $comment . ' ' . $this->getRandomEmoji('general');
        }
        
        $topic = $analysis['topics'][0];
        $topicEmojis = $this->emojis[$topic] ?? $this->emojis['general'];
        
        // Add 1-3 emojis
        $emojiCount = rand(1, 3);
        $selectedEmojis = array_rand($topicEmojis, min($emojiCount, count($topicEmojis)));
        
        if (!is_array($selectedEmojis)) {
            $selectedEmojis = [$selectedEmojis];
        }
        
        $emojisToAdd = [];
        foreach ($selectedEmojis as $index) {
            $emojisToAdd[] = $topicEmojis[$index];
        }
        
        return $comment . ' ' . implode('', $emojisToAdd);
    }

    /**
     * Apply slang variations for natural feel
     */
    private function applySlangVariations(string $comment, array $profile): string
    {
        // Apply variations based on profile characteristics
        foreach ($this->slangVariations as $formal => $casual) {
            if (rand(1, 100) <= 30) { // 30% chance to apply variation
                $comment = str_ireplace($formal, $casual, $comment);
            }
        }
        
        return $comment;
    }

    /**
     * Initialize comment templates
     */
    private function initializeTemplates(): void
    {
        $this->commentTemplates = [
            'fitness' => [
                'positive' => [
                    "¡Qué entreno más brutal! Te ves increíble 💪",
                    "Eres pura inspiración, reina! No pares nunca ✨",
                    "Esa técnica está perfecta! Eres una máquina 🔥",
                    "Lo haces ver tan fácil! Eres toda una diosa",
                    "Exactamente la motivación que necesitaba hoy!",
                    "Tu dedicación es admirable! Sigue así, bella 💕",
                    "Cada día más fuerte! Me inspiras muchísimo",
                    "No manches, qué bestia! Tu resistencia es goals",
                    "Ese workout se ve insano! Pero te queda perfecto",
                    "Girl, me tienes muerta de envidia con ese cuerpazo",
                    "Tu disciplina es de otro level! Respect 🙌",
                    "Amé este entreno! Definitivamente lo voy a intentar",
                    "Te juro que me dan ganas de ir al gym ya mismo",
                    "Esa fuerza mental que tienes es todo lo que admiro",
                    "Beast mode activado! Me encanta tu energía",
                    "Workout queen! Siempre dándolo todo",
                    "Tu constancia me tiene shook! Eres un ejemplo"
                ],
                'neutral' => [
                    "¿Cuál es tu ejercicio favorito de esta rutina?",
                    "¿Cuánto tiempo te tomó este workout?",
                    "Me encanta seguir tu journey fitness 👏",
                    "Siempre tan constante con tu entrenamiento",
                    "Tu progreso es increíble de ver",
                    "¿Qué suplementos recomiendas?",
                    "Necesito esa rutina completa, por favor",
                    "¿Entrenas todos los días o tienes rest days?",
                    "Tu playlist de gym debe estar fire! ¿La compartes?",
                    "¿A qué hora prefieres entrenar? Morning o evening?",
                    "¿Qué comes después de estos workouts tan intensos?",
                    "Girl, ¿cuánto tiempo llevas entrenando así?",
                    "¿Tienes algún trainer o eres autodidacta?",
                    "¿Cuál ha sido tu mayor reto en el fitness?",
                    "¿Qué consejo le darías a alguien que está empezando?",
                    "¿Prefieres cardio o pesas? Se nota que dominas ambos",
                    "Tu forma está on point! ¿Estudias kinesiología?"
                ]
            ],
            'food' => [
                'positive' => [
                    "¡Se ve delicioso! Se me hace agua la boca 🤤",
                    "Siempre preparas la comida más rica!",
                    "Necesito esta receta YA! Se ve espectacular",
                    "Deberías abrir un restaurante, en serio!",
                    "Ya lo agregué a mi lista de pendientes! 😍",
                    "Qué rico se ve! Eres toda una chef",
                    "Tus fotos de comida son arte puro 📸",
                    "No manches, esto se ve gourmet level! 🍽️",
                    "Girl, me acabas de dar hambre! Se ve brutal",
                    "Esa presentación está de revista! Chef vibes",
                    "Te juro que me transportaste a ese sabor",
                    "Food porn at its finest! Me encanta",
                    "Ufff, qué rico debe estar! Me invitas? 😂",
                    "Este plato está hecho con puro amor, se nota",
                    "Masterchef quien? Tu cocinas mejor que ellos",
                    "Mi abuela estaría orgullosa de esta presentación",
                    "Food blogger vibes! Amas lo que haces y se nota"
                ],
                'neutral' => [
                    "¿Cuál es el ingrediente secreto?",
                    "¿Cuánto tiempo te tomó hacer esto?",
                    "¿De dónde sacaste esta receta?",
                    "¿Está tan rico como se ve?",
                    "Tu photography de comida está on point",
                    "¿Es muy difícil de hacer?",
                    "Comparte la receta completa, please",
                    "¿Es una receta familiar o la inventaste?",
                    "¿Cuántas calorías tiene esto? (asking for a friend)",
                    "¿Se puede hacer versión vegana/fitness?",
                    "¿En qué supermercado compraste los ingredientes?",
                    "¿Lo hiciste desde cero o tuviste ayuda?",
                    "¿Cuál fue la parte más difícil de preparar?",
                    "¿Con qué bebida lo acompañarías?",
                    "¿Lo harías otra vez o fue mucho trabajo?",
                    "¿Tienes más recetas así de aesthetic?",
                    "¿Cuántas personas rinde esta porción?"
                ]
            ],
            'travel' => [
                'positive' => [
                    "¡Qué vista más espectacular! Me muero de envidia 😍",
                    "Viviendo tu mejor vida! Se ve increíble",
                    "Travel goals al máximo! Qué envidia ✈️",
                    "Qué lugar tan mágico! Gracias por compartir",
                    "Tus aventuras siempre me inspiran a viajar más",
                    "Esto es el paraíso! Qué suerte tienes",
                    "Cada foto tuya es una postal perfecta",
                    "No manches, ese lugar se ve surrealista! 🌅",
                    "Girl, me acabas de dar travel fever! Qué hermoso",
                    "Uff, esa view está out of this world! 🌍",
                    "Te odio sanamente! Qué lugar más epic",
                    "Wanderlust activated! Ya quiero estar ahí",
                    "Tus viajes siempre son goals! Living the dream",
                    "Esta foto grita FREEDOM! Me encanta tu vibe",
                    "Adventure queen! Siempre en lugares increíbles",
                    "Tu life is like a movie! Cada destino mejor que el anterior",
                    "Blessed with views like this! Qué lucky eres"
                ],
                'neutral' => [
                    "¿Cómo estuvo el clima por allá?",
                    "¿Recomendarías este lugar?",
                    "¿Cuál fue tu parte favorita del viaje?",
                    "Los colores de esta foto están espectaculares",
                    "Ya agregué este destino a mi bucket list!",
                    "¿Cuántos días estuviste ahí?",
                    "Necesito todos los tips de este viaje",
                    "¿Fue caro llegar hasta ahí?",
                    "¿Viajaste sola o con compañía?",
                    "¿Cuál fue el flight más largo que tomaste?",
                    "¿Tuviste que vacunarte especial para ir ahí?",
                    "¿La comida local qué tal estuvo?",
                    "¿Hablaban inglés o tuviste language barrier?",
                    "¿Cuál fue tu actividad favorita del lugar?",
                    "¿Lo organizaste tú o con agencia de viajes?",
                    "¿Cuánto tiempo planificaste este trip?",
                    "¿Ya tienes en mente tu próximo destino?"
                ]
            ],
            'fashion' => [
                'positive' => [
                    "Tu estilo siempre tan on point! Eres icónica ✨",
                    "Obsesionada con este look! ¿De dónde es?",
                    "Tienes el mejor gusto para vestirte!",
                    "Este outfit es todo! Eres pura elegancia 🔥",
                    "Ícono de estilo! Me encanta como combinas",
                    "Siempre tan fashion! Eres mi inspiración",
                    "Te ves espectacular! Qué buen gusto tienes",
                    "Girl, este fit está SICK! Me mata tu style 💯",
                    "No manches, qué outfit más fire! Te ves brutal",
                    "Fashion icon behavior! Siempre serving looks",
                    "Este lewk está que mata! Pure fashion inspo",
                    "Uff, qué manera de vestirse! Tienes el don",
                    "Style queen! Cada outfit mejor que el anterior",
                    "Tu closet game es insuperable! Goals totales",
                    "Fashion week vibes! Estás ready for any runway",
                    "Ese fit está blessed! Te queda como anillo al dedo",
                    "Style influencer del año! Me tienes obsesionada"
                ],
                'neutral' => [
                    "Me encanta esta combinación de colores",
                    "¿Dónde conseguiste esta pieza tan linda?",
                    "Tu closet debe ser increíble",
                    "Siempre adelantada a las tendencias",
                    "Esto le quedaría divino a cualquiera",
                    "¿Es de alguna marca en particular?",
                    "Necesito saber dónde compraste esto",
                    "¿Es designer o encontraste este treasure en algún thrift?",
                    "¿Cuál es tu tienda favorita para comprar?",
                    "¿Planeas tus outfits con tiempo o eres espontánea?",
                    "¿Cuál es tu pieza favorita de todo el look?",
                    "¿Te inspiraste en alguna celeb para este outfit?",
                    "¿Cómo le haces para que todo te quede tan bien?",
                    "¿Tienes stylist o tu sola armas estos looks?",
                    "¿Cuál ha sido tu purchase más expensive pero worth it?",
                    "¿Prefieres invertir en basics o en statement pieces?",
                    "¿Cuál es tu fashion rule que nunca rompes?"
                ]
            ],
            'beauty' => [
                'positive' => [
                    "Tu makeup está flawless! Te ves radiante ✨",
                    "Ese glow es todo! ¿Qué productos usaste?",
                    "Siempre te ves absolutamente hermosa",
                    "Este look es pura perfección! Diosa total 🔥",
                    "Beauty goals! Eres una reina",
                    "Qué piel más perfecta! Me inspiras",
                    "Te ves como una muñeca! Hermosa",
                    "Girl, ese beat está PERFECTO! MUA vibes 💄",
                    "No manches, qué skin tan glowy! Dame tus secretos",
                    "Uff, qué manera de maquillarse! Art level",
                    "Ese contour está chef's kiss! Perfection",
                    "Beauty guru behavior! Teach me your ways",
                    "Tu skin care game debe estar blessed!",
                    "Goddess vibes activated! Te ves celestial",
                    "Makeup artist who? Tu tienes the magic touch",
                    "Esa técnica de blending está out of this world",
                    "Natural beauty enhanced to perfection! Queen"
                ],
                'neutral' => [
                    "¿Qué productos usaste para este look?",
                    "¿Cómo logras tener la piel tan suave?",
                    "Este color te queda divino",
                    "Tus skills de makeup son increíbles",
                    "¿Cuál es tu rutina de skincare?",
                    "¿Qué base de maquillaje recomiendas?",
                    "Necesito un tutorial de este look",
                    "¿Cuánto tiempo te tomó hacer este beat completo?",
                    "¿Usas primer o tu piel es naturally perfect?",
                    "¿Cuál es tu brush favorita para blending?",
                    "¿Prefieres drugstore o high end products?",
                    "¿Te maquillas tú sola o tienes MUA?",
                    "¿Cuál ha sido tu beauty hack que cambió todo?",
                    "¿Usas setting spray o powder para que dure más?",
                    "¿Cuál es tu step favorito del makeup routine?",
                    "¿Haces skincare diferente para days de makeup heavy?",
                    "¿Qué recomiendas para beginners en makeup?"
                ]
            ],
            'tech' => [
                'positive' => [
                    "Este gadget se ve increíble! Buena review",
                    "Gracias por la reseña tan honesta!",
                    "Esto parece un game-changer! 🔥",
                    "Tu contenido tech siempre es súper útil",
                    "Definitivamente lo voy a considerar comprar!",
                    "Me convenciste! Ya lo quiero",
                    "Siempre nos das los mejores reviews",
                    "Tech queen! Siempre con lo último y mejor 📱",
                    "Girl, tu setup está goals! Todo se ve premium",
                    "No manches, este review está súper detailed! Thanks",
                    "Future vibes! Siempre adelantada con la tech",
                    "Uff, qué tech tan cool! Me encanta tu aesthetic",
                    "Tech guru behavior! Siempre nos educas",
                    "Este unboxing me tiene hypnotizada! Qué aesthetic",
                    "Gadget lover vibes! Tu taste en tech es impecable",
                    "Blessed with all the coolest tech! Lucky you",
                    "Tu content tech es addictive! Siempre aprendo algo"
                ],
                'neutral' => [
                    "¿Cómo está la duración de la batería?",
                    "¿Vale la pena la inversión?",
                    "¿Cuál es el precio de esto?",
                    "¿Lo recomendarías para principiantes?",
                    "Tu setup se ve súper clean y organizado",
                    "¿Dónde lo compraste?",
                    "¿Es fácil de usar?",
                    "¿Viene con warranty o protection plan?",
                    "¿Lo comparaste con otras opciones del market?",
                    "¿Cuál es tu feature favorita del device?",
                    "¿Tuviste algún issue o todo perfect desde day one?",
                    "¿Es compatible con otros devices que tienes?",
                    "¿Cuánto storage tiene y es expandible?",
                    "¿La calidad está worth el price point?",
                    "¿Recomiendas algún accessory adicional?",
                    "¿Cómo es el customer service de la brand?",
                    "¿Ya tienes planned tu next tech purchase?"
                ]
            ],
            'lifestyle' => [
                'positive' => [
                    "Tu vida siempre se ve tan picture perfect! ✨",
                    "Viviendo tu mejor vida! Esto está hermoso",
                    "Haces que todo se vea tan effortless",
                    "Esta aesthetic es absolutamente everything!",
                    "Tu contenido siempre alegra mi día 🌟",
                    "Qué vida tan inspiradora tienes!",
                    "Eres pura inspiración de vida, reina",
                    "Girl, your life is goals! Todo se ve tan dreamy",
                    "No manches, qué aesthetic tan cohesiva! Me encanta",
                    "Uff, tu daily routine se ve de película! Goals",
                    "Main character energy! Siempre viviendo tu best life",
                    "Blessed life vibes! Todo lo que tocas se ve hermoso",
                    "Your vibe is immaculate! Pure positive energy",
                    "Living the dream life! Each day better than the last",
                    "Aspirational queen! Tu lifestyle es pure inspo",
                    "Aesthetic goddess! Tu feed es arte puro",
                    "Life coach vibes! Siempre motivándonos a más"
                ],
                'neutral' => [
                    "Me encanta ver glimpses de tu día a día",
                    "Tu aesthetic siempre tan cohesiva",
                    "¿Cómo haces para mantenerte tan positiva?",
                    "Tu vida se ve tan balanceada",
                    "Siempre disfruto tu contenido ❤️",
                    "¿Cuál es tu secreto para estar tan zen?",
                    "Tus posts siempre son tan aspiracionales",
                    "¿Cuál es tu morning routine que te pone así de bien?",
                    "¿Cómo organizas tu time para hacer todo lo que haces?",
                    "¿Qué app usas para planning y productivity?",
                    "¿Cuál es tu way favorita de self-care?",
                    "¿Tienes algún ritual específico para good vibes?",
                    "¿Cuál es tu lugar favorito de tu casa para relajarte?",
                    "¿Qué te ayuda a mantener ese mindset tan positivo?",
                    "¿Tienes algún book o podcast que recomiendas?",
                    "¿Cuál es tu guilty pleasure que te hace happy?",
                    "¿Cómo balanceas work life con personal time?"
                ]
            ],
            'supportive' => [
                'Tú puedes con todo! Sigue adelante, reina 💪',
                'Te mando toda la buena vibra ✨',
                'Tu fuerza es inspiradora!',
                'Vienen días mejores! Mantente fuerte',
                'Estás manejando esto como una campeona',
                'Eres más fuerte de lo que imaginas',
                'Todo pasa por algo! Tú puedes',
                'Qué admirable tu actitud! Sigue así',
                'Girl, eres una warrior! Todo va a estar bien',
                'No manches, qué fuerza tienes! Me inspiras',
                'Uff, tu resilience es goals! Keep going queen',
                'Eres pure strength! This too shall pass',
                'Your spirit is unbreakable! Proud of you',
                'Sending you all the love and light! 🤗',
                'You got this, babe! One day at a time',
                'Tu energy es imparable! Nothing can stop you',
                'Believe in yourself! Eres más capaz de lo que crees',
                'Your journey is inspiring! Keep shining bright'
            ],
            'appreciative' => [
                'Gracias por compartir esto con nosotras!',
                'Siempre amo tu contenido ❤️',
                'Tus posts siempre mejoran mi día',
                'Agradecida por tu autenticidad',
                'Sigue siendo increíble! 🌟',
                'Thanks por ser tan real siempre',
                'Tu honestidad es lo que más admiro',
                'Qué suerte tenemos de seguirte',
                'Girl, appreciate you so much! Eres un angel',
                'No manches, qué lucky somos de tenerte!',
                'Uff, tu content es pure gold! Grateful always',
                'Your authenticity is everything! Never change',
                'Blessed to follow tu journey! Thanks for sharing',
                'Tu realness es lo que más valoro! Keep it up',
                'Grateful for your vulnerability! It helps so much',
                'Your posts are like therapy! Thanks for existing',
                'Appreciate you being you! Pure inspiration daily',
                'Your energy is contagious! Thanks for the vibes'
            ],
            'curious' => [
                '¡Cuéntame más de esto!',
                '¿Cómo descubriste esto?',
                '¿Qué te inspiró para este post?',
                '¡Esto está súper interesante!',
                'Tengo mil preguntas! 🤔',
                '¿Puedes dar más detalles?',
                'Girl, necesito saber todo!',
                '¿Dónde puedo aprender más de esto?',
                'Esto me despertó la curiosidad total',
                'No manches, qué interesting! Tell me more'
            ],
            'engaging' => [
                '¡Esto merece mil likes más!',
                '¡Lo voy a compartir con mis amigas!',
                'Todo el mundo necesita ver esto',
                '¡Esto me alegró el día! 😊',
                '¡Más contenido así por favor!',
                'Girl, esto necesita más recognition!',
                'Viral vibes! Todo mundo debe verlo',
                'Esto es gold! Sharing ASAP',
                'Pure content que todos necesitamos',
                'Este post es todo lo que está bien!'
            ],
            'general' => [
                '¡Amo esto! ❤️',
                '¡Increíble como siempre! ✨',
                '¡Qué bueno! 🔥',
                '¡Perfecto! 💯',
                '¡Esto es todo! 🙌',
                'Love it!',
                'Hermoso! ✨',
                'Qué lindo!',
                'Me encanta!',
                'Brutal! 🔥'
            ]
        ];
    }

    /**
     * Initialize emoji collections
     */
    private function initializeEmojis(): void
    {
        $this->emojis = [
            'fitness' => ['💪', '🔥', '🏋️‍♀️', '🏋️‍♂️', '🏃‍♀️', '🏃‍♂️', '⚡', '🎯', '👏', '🙌'],
            'food' => ['😋', '🤤', '👨‍🍳', '👩‍🍳', '🍽️', '📸', '✨', '👌', '😍', '🔥'],
            'travel' => ['🌍', '✈️', '🌅', '🌴', '🏖️', '🗺️', '📸', '😍', '🌟', '🔥'],
            'fashion' => ['✨', '👗', '👠', '💄', '🔥', '😍', '👌', '💯', '🌟', '💅'],
            'beauty' => ['✨', '💄', '👄', '😍', '🌟', '💅', '🔥', '💯', '👑', '💆‍♀️'],
            'tech' => ['🤖', '📱', '💻', '🔥', '⚡', '🚀', '💯', '👌', '🎯', '✨'],
            'lifestyle' => ['✨', '❤️', '🌟', '😊', '🙌', '💕', '🌸', '☀️', '🌈', '💫'],
            'general' => ['❤️', '✨', '🔥', '💯', '🙌', '👏', '😍', '🌟', '💕', '👌']
        ];
    }

    /**
     * Initialize slang variations
     */
    private function initializeSlangVariations(): void
    {
        $this->slangVariations = [
            // Spanish variations
            'muy' => 'súper',
            'realmente' => 'de verdad',
            'increíble' => 'brutal',
            'fantástico' => 'genial',
            'hermoso' => 'precioso',
            'excelente' => 'perfecto',
            'maravilloso' => 'divino',
            'bueno' => 'chévere',
            'genial' => 'fire',
            'espectacular' => 'sick',
            'perfecto' => 'goals',
            // English variations
            'very' => 'so',
            'really' => 'really',
            'awesome' => 'amazing',
            'fantastic' => 'incredible',
            'beautiful' => 'gorgeous',
            'excellent' => 'perfect',
            'wonderful' => 'amazing',
            'great' => 'amazing',
            'good' => 'good',
            'amazing' => 'fire',
            'incredible' => 'sick',
            'perfect' => 'goals'
        ];
    }

    /**
     * Helper methods for template replacement
     */
    private function getTimeReference(array $analysis): string
    {
        if (!empty($analysis['time_indicators'])) {
            return $analysis['time_indicators'][0];
        }
        
        $hour = date('H');
        // Randomly choose Spanish or English for time references
        $timeOptions = [
            'morning' => ['mañana', 'morning'],
            'afternoon' => ['tarde', 'afternoon'], 
            'evening' => ['noche', 'evening'],
            'night' => ['noche', 'night']
        ];
        
        if ($hour < 12) {
            return $timeOptions['morning'][array_rand($timeOptions['morning'])];
        }
        if ($hour < 17) {
            return $timeOptions['afternoon'][array_rand($timeOptions['afternoon'])];
        }
        if ($hour < 21) {
            return $timeOptions['evening'][array_rand($timeOptions['evening'])];
        }
        return $timeOptions['night'][array_rand($timeOptions['night'])];
    }

    private function getTopicReference(array $analysis): string
    {
        if (!empty($analysis['topics'])) {
            return $analysis['topics'][0];
        }
        
        // Default topic references in Spanish and English
        $defaultTopics = ['contenido', 'content', 'post', 'foto', 'pic', 'imagen', 'image'];
        return $defaultTopics[array_rand($defaultTopics)];
    }

    private function getMoodWord(string $mood): string
    {
        $moodWords = [
            'positive' => [
                // Spanish
                'increíble', 'fantástico', 'genial', 'brutal', 'espectacular', 'hermoso', 'perfecto', 'excelente', 'maravilloso', 'divino',
                // English
                'amazing', 'incredible', 'fantastic', 'awesome', 'brilliant', 'stunning', 'gorgeous', 'perfect', 'excellent', 'wonderful'
            ],
            'negative' => [
                // Spanish
                'desafiante', 'complicado', 'difícil', 'duro', 'tough', 'retador',
                // English
                'challenging', 'tough', 'difficult', 'hard', 'complicated'
            ],
            'neutral' => [
                // Spanish
                'interesante', 'chévere', 'cool', 'bueno', 'lindo', 'genial',
                // English
                'interesting', 'nice', 'cool', 'good', 'neat', 'decent'
            ]
        ];
        
        $words = $moodWords[$mood] ?? $moodWords['neutral'];
        return $words[array_rand($words)];
    }

    private function generateQuestion(array $analysis): string
    {
        $questions = [
            // Spanish
            '¿Cómo hiciste esto?',
            '¿Qué te inspiró para esto?',
            '¿Algún tip que puedas compartir?',
            '¿De dónde sacaste esta idea?',
            '¿Puedes dar más detalles?',
            '¿Cómo lo lograste?',
            '¿Cuál es tu secreto?',
            '¿Dónde aprendiste esto?',
            '¿Me enseñas cómo?',
            '¿Qué recomiendas?',
            // English  
            'How did you do this?',
            'What inspired this?',
            'Any tips to share?',
            'Where did you get this idea?',
            'Can you share more details?',
            'How do you do it?',
            'What\'s your secret?',
            'Where did you learn this?',
            'Can you teach me?',
            'What do you recommend?'
        ];
        
        return $questions[array_rand($questions)];
    }

    private function getRandomCompliment(): string
    {
        $compliments = [
            // Spanish
            'se ve increíble',
            'está espectacular',
            'es súper inspirador',
            'está absolutamente hermoso',
            'es perfecto',
            'se ve brutal',
            'está divino',
            'es una belleza',
            'está goals',
            'se ve fire',
            // English
            'looks amazing',
            'is incredible', 
            'is so inspiring',
            'is absolutely beautiful',
            'is perfect',
            'looks stunning',
            'is gorgeous',
            'is breathtaking',
            'looks fire',
            'is goals'
        ];
        
        return $compliments[array_rand($compliments)];
    }

    private function getRandomEmoji(string $category): string
    {
        $emojis = $this->emojis[$category] ?? $this->emojis['general'];
        return $emojis[array_rand($emojis)];
    }

    private function makeMoreFormal(string $comment): string
    {
        // Remove excessive exclamation marks
        $comment = preg_replace('/!+/', '!', $comment);
        
        // Replace casual words (bilingual)
        $replacements = [
            // English
            'awesome' => 'excellent',
            'cool' => 'impressive', 
            'amazing' => 'remarkable',
            'sick' => 'excellent',
            'fire' => 'outstanding',
            'lit' => 'impressive',
            'dope' => 'excellent',
            'goals' => 'inspiring',
            // Spanish
            'brutal' => 'excelente',
            'chévere' => 'impresionante',
            'fire' => 'destacado',
            'sick' => 'excelente',
            'goals' => 'inspirador'
        ];
        
        foreach ($replacements as $casual => $formal) {
            $comment = str_ireplace($casual, $formal, $comment);
        }
        
        return $comment;
    }

    private function makeMoreCasual(string $comment): string
    {
        // Add more exclamation marks occasionally
        if (rand(1, 100) <= 30) {
            $comment = str_replace('!', '!!', $comment);
        }
        
        return $comment;
    }

    private function getFallbackComment(): string
    {
        $fallbacks = [
            // Spanish
            '¡Me encanta! ❤️',
            '¡Increíble! ✨',
            '¡Qué bueno! 🔥',
            '¡Perfecto! 💯',
            '¡Brutal! 🙌',
            '¡Divino! ✨',
            '¡Hermoso! 💕',
            '¡Genial! 🌟',
            // English
            'Love this! ❤️',
            'Amazing! ✨',
            'So good! 🔥',
            'Perfect! 💯',
            'Incredible! 🙌',
            'Gorgeous! ✨',
            'Beautiful! 💕',
            'Awesome! 🌟'
        ];
        
        return $fallbacks[array_rand($fallbacks)];
    }
}
