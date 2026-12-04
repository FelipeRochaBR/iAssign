<?php
/**
 * IfrTutor_LearnerBehavior — mensagens inconsistentes do aluno e regras de segurança pedagógica (Tutor.md, item 9).
 *
 * Detecta: "só queria a resposta", frustração/abandono, ansiedade, assunto de outra disciplina, pedido de explicação mais
 * simples, pergunta ambígua e idioma diferente do da interface. Para cada caso há uma resposta deterministica (5 idiomas),
 * com limite de repetição e caminho para pedir ajuda ao professor. Classe PURA (testada em tests/tutor/run.php).
 */
class IfrTutor_LearnerBehavior {

    const PATTERNS = [
        'quer_resposta' => '/(so|apenas|somente)\s+(queria|quero|preciso)\s+(a\s+)?resposta|me\s+(da|diz|fala|passa)\s+(a\s+)?resposta|qual\s+e\s+a\s+resposta\s*\?*$|just\s+(want|need)\s+the\s+answer|give\s+me\s+the\s+answer|tell\s+me\s+the\s+answer|solo\s+quiero\s+la\s+respuesta|dame\s+la\s+respuesta|je\s+veux\s+juste\s+la\s+reponse|donne.moi\s+la\s+reponse|voglio\s+solo\s+la\s+risposta|dammi\s+la\s+risposta/u',
        'frustracao'    => '/(odeio|detesto|que\s+saco|to\s+cansad|cansei|chato|nao\s+aguento|desisto|quero\s+parar|vou\s+embora|sou\s+burr|nao\s+sou\s+capaz)|i\s+hate|so\s+boring|i\s+give\s+up|i\s+quit|i\s+am\s+stupid|this\s+is\s+stupid|odio\s+esto|me\s+rindo|me\s+canse|je\s+deteste|j\s+abandonne|j\s+en\s+ai\s+marre|odio\s+questo|mi\s+arrendo|basta/u',
        'ansiedade'     => '/(tenho\s+medo|estou\s+nervos|ansios|vou\s+reprovar|vou\s+tirar\s+zero|medo\s+de\s+errar)|i\s+am\s+scared|i\s+am\s+nervous|i\s+am\s+afraid\s+to|tengo\s+miedo|estoy\s+nervios|j\s+ai\s+peur|je\s+suis\s+stress|ho\s+paura|sono\s+ansios/u',
        'mais_simples'  => '/(mais\s+simples|explica\s+(de\s+novo|outra\s+vez|melhor)|nao\s+entendi\s+nada|nao\s+entendi)|simpler|explain\s+again|i\s+do\s+not\s+understand|i\s+did\s+not\s+understand|mas\s+simple|explica\s+de\s+nuevo|no\s+entendi|plus\s+simple|explique\s+encore|je\s+n\s+ai\s+pas\s+compris|piu\s+semplice|spiega\s+di\s+nuovo|non\s+ho\s+capito/u',
        'outra_disciplina' => '/\b(historia|geografia|biologia|quimica|fisica|ingles|portugues|redacao|futebol|musica|filme|jogo\s+de\s+tiro|politica|capital\s+d[eo]|presidente|receita\s+de|history|geography|biology|chemistry|physics|football|soccer|movie|president|recipe|poem|essay|historia|geografia|biologia|quimica|fisica|ingles|futbol|musica|pelicula|presidente|receta|histoire|geographie|biologie|chimie|physique|football|film|recette|storia|geografia|biologia|chimica|fisica|calcio|film|ricetta)\b/u',
        'ambiguo'       => '/^(e\s+)?(isso|esse|esta|aquele|it|that|this|eso|esto|ca|ceci|questo|quello)\s*\??$|^\s*\?+\s*$|^(ok|ta|tá|certo|sim|nao|não|yes|no|si|oui|non|sì)\s*[.!?]*$/u',
    ];

    const REPLIES = [
        'quer_resposta' => [
            'pt' => 'Entendo que você quer a resposta logo, mas é pensando que o seu cérebro aprende de verdade. Eu não vou dar a resposta pronta; vou dar uma pista pequena. Vamos tentar só o primeiro passo: o que você percebe na figura?',
            'en' => 'I understand you want the answer quickly, but thinking is how your brain really learns. I will not give the ready answer; I will give a small clue. Let us try only the first step: what do you notice in the figure?',
            'es' => 'Entiendo que quieres la respuesta rápido, pero pensando es como tu cerebro aprende de verdad. No daré la respuesta lista; te daré una pista pequeña. Probemos solo el primer paso: ¿qué notas en la figura?',
            'fr' => 'Je comprends que tu veux la réponse vite, mais c\'est en réfléchissant que ton cerveau apprend vraiment. Je ne donnerai pas la réponse toute faite ; je te donne un petit indice. Essayons seulement la première étape : que remarques-tu sur la figure ?',
            'it' => 'Capisco che vuoi subito la risposta, ma è pensando che il cervello impara davvero. Non darò la risposta pronta; ti darò un piccolo indizio. Proviamo solo il primo passo: cosa noti nella figura?',
        ],
        'frustracao' => [
            'pt' => 'Tudo bem se isto está difícil agora: errar faz parte de aprender. Vamos mais devagar e com uma coisa de cada vez. Quer olhar a figura comigo e me dizer só o que você vê?',
            'en' => 'It is okay if this feels hard right now: mistakes are part of learning. Let us go slower, one thing at a time. Do you want to look at the figure with me and just tell me what you see?',
            'es' => 'Está bien si esto se siente difícil ahora: equivocarse es parte de aprender. Vamos más despacio, una cosa a la vez. ¿Quieres mirar la figura conmigo y decirme solo lo que ves?',
            'fr' => 'Ce n\'est pas grave si c\'est difficile maintenant : se tromper fait partie de l\'apprentissage. Allons plus doucement, une chose à la fois. Veux-tu regarder la figure avec moi et me dire seulement ce que tu vois ?',
            'it' => 'Va bene se ora è difficile: sbagliare fa parte dell\'imparare. Andiamo più piano, una cosa alla volta. Vuoi guardare la figura con me e dirmi solo cosa vedi?',
        ],
        'ansiedade' => [
            'pt' => 'Respire fundo: aqui não tem nota nem pressa, e errar não tem problema. Vamos juntos, no seu ritmo. Qual parte da figura você consegue me descrever?',
            'en' => 'Take a deep breath: there is no grade and no rush here, and mistakes are fine. We go together, at your pace. Which part of the figure can you describe to me?',
            'es' => 'Respira hondo: aquí no hay nota ni prisa, y equivocarse no es un problema. Vamos juntos, a tu ritmo. ¿Qué parte de la figura puedes describirme?',
            'fr' => 'Respire profondément : ici il n\'y a ni note ni hâte, et se tromper n\'est pas grave. Avançons ensemble, à ton rythme. Quelle partie de la figure peux-tu me décrire ?',
            'it' => 'Respira a fondo: qui non ci sono voti né fretta, e sbagliare va bene. Andiamo insieme, al tuo ritmo. Quale parte della figura riesci a descrivermi?',
        ],
        'outra_disciplina' => [
            'pt' => 'Eu ajudo só com frações, nos erros que você cometeu nos jogos. Para esse outro assunto, fale com o seu professor. Voltando às frações: o que você percebe na figura do seu erro?',
            'en' => 'I only help with fractions, with the mistakes you made in the games. For that other subject, please talk to your teacher. Back to fractions: what do you notice in the figure of your mistake?',
            'es' => 'Solo ayudo con fracciones, con los errores que cometiste en los juegos. Para ese otro tema, habla con tu profesor. Volviendo a las fracciones: ¿qué notas en la figura de tu error?',
            'fr' => 'Je n\'aide qu\'avec les fractions, pour les erreurs faites dans les jeux. Pour cet autre sujet, parle à ton professeur. Revenons aux fractions : que remarques-tu sur la figure de ton erreur ?',
            'it' => 'Aiuto solo con le frazioni, negli errori fatti nei giochi. Per quell\'altro argomento parla con il tuo insegnante. Torniamo alle frazioni: cosa noti nella figura del tuo errore?',
        ],
        'ambiguo' => [
            'pt' => 'Não consegui entender bem. Pode explicar com as suas palavras o que você pensou, ou dizer qual parte da figura ficou confusa?',
            'en' => 'I could not quite understand. Can you explain in your own words what you thought, or say which part of the figure was confusing?',
            'es' => 'No logré entender bien. ¿Puedes explicar con tus palabras lo que pensaste, o decir qué parte de la figura te confundió?',
            'fr' => 'Je n\'ai pas bien compris. Peux-tu expliquer avec tes mots ce que tu as pensé, ou dire quelle partie de la figure t\'a embrouillé ?',
            'it' => 'Non sono riuscito a capire bene. Puoi spiegare con parole tue cosa hai pensato, o dire quale parte della figura ti ha confuso?',
        ],
        'repeticao' => [
            'pt' => 'Já tentamos isso algumas vezes e tudo bem não ter chegado lá ainda. Que tal pedir uma ajuda ao seu professor com esta figura e voltar depois comigo? Se quiser continuar agora, me diga: qual é a parte mais difícil?',
            'en' => 'We have tried this a few times and it is okay not to be there yet. How about asking your teacher for help with this figure and coming back to me later? If you want to continue now, tell me: which part is hardest?',
            'es' => 'Ya lo intentamos varias veces y está bien no haberlo logrado aún. ¿Qué tal pedir ayuda a tu profesor con esta figura y volver conmigo después? Si quieres seguir ahora, dime: ¿qué parte es la más difícil?',
            'fr' => 'Nous avons essayé plusieurs fois et ce n\'est pas grave de ne pas y être encore. Et si tu demandais de l\'aide à ton professeur pour cette figure avant de revenir ? Si tu veux continuer maintenant, dis-moi : quelle partie est la plus difficile ?',
            'it' => 'Abbiamo provato diverse volte e va bene non esserci ancora riusciti. Che ne dici di chiedere aiuto al tuo insegnante con questa figura e tornare poi da me? Se vuoi continuare ora, dimmi: quale parte è la più difficile?',
        ],
    ];

    /** Tipo de comportamento detectado na mensagem do aluno (ou null). Ordem = prioridade. */
    public static function detect(string $text): ?string {
        $t = trim(IfrTutor_FractionMath::fold($text));
        if ($t === '') return null;
        foreach (['ansiedade', 'frustracao', 'quer_resposta', 'outra_disciplina', 'mais_simples', 'ambiguo'] as $k) {
            if (preg_match(self::PATTERNS[$k], $t)) return $k;
        }
        return null;
    }

    /** O que o tutor faz: 'reply' (resposta fixa, sem LLM) | 'simplify' (segue, mas com explicação mais simples) | null. */
    public static function reaction(?string $behavior): ?string {
        if (in_array($behavior, ['quer_resposta', 'frustracao', 'ansiedade', 'outra_disciplina', 'ambiguo'], true)) return 'reply';
        if ($behavior === 'mais_simples') return 'simplify';
        return null;
    }

    public static function reply(string $kind, string $lang): string {
        $set = self::REPLIES[isset(self::REPLIES[$kind]) ? $kind : 'ambiguo'];
        return $set[isset($set[$lang]) ? $lang : 'pt'];
    }

    /** Depois de N respostas fixas seguidas, indica o professor em vez de repetir. */
    public static function repetition_limit(int $fixedRepliesInRow): bool { return $fixedRepliesInRow >= 3; }
}
