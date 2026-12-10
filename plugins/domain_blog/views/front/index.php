<?php

declare(strict_types=1);

/**
 * @var list<\DomainSystem\Plugins\domain_blog\DTO\BlogPostDto> $posts
 * @var string $baseUrl
 */
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blog &amp; Guias de Compra</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; line-height: 1.6; }
        .wrap { max-width: 1080px; margin: 0 auto; padding: 36px 18px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 20px; margin-top: 24px; }
        .card { background: #fff; border: 1px solid rgba(15,23,42,0.1); border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
        .card img { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; display: block; }
        .card-body { padding: 16px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
        .card-title { margin: 0; font-size: 18px; }
        .card-title a { color: #0f172a; text-decoration: none; }
        .card-cat { font-size: 11.5px; font-weight: 700; color: #d97706; text-transform: uppercase; }
    </style>
</head>
<body>
    <main class="wrap">
        <h1 style="margin: 0;">Blog &amp; Guias de Compra</h1>
        <p style="color: #475569; margin-top: 6px;">Reviews honestos, comparativos e dicas para você comprar melhor.</p>
        <?php if ($posts === []): ?>
            <p style="margin-top: 28px; color: #64748b;">Nenhum artigo publicado ainda.</p>
        <?php else: ?>
            <div class="grid">
                <?php foreach ($posts as $p): ?>
                    <article class="card">
                        <?php if ($p->coverImageUrl !== ''): ?>
                            <a href="<?= $esc($baseUrl . '/blog/' . $p->slug) ?>">
                                <img src="<?= $esc($p->coverImageUrl) ?>" alt="<?= $esc($p->title) ?>" width="480" height="270" loading="lazy" decoding="async">
                            </a>
                        <?php endif; ?>
                        <div class="card-body">
                            <span class="card-cat"><?= $esc($p->category) ?></span>
                            <h2 class="card-title"><a href="<?= $esc($baseUrl . '/blog/' . $p->slug) ?>"><?= $esc($p->title) ?></a></h2>
                            <?php if ($p->excerpt !== ''): ?>
                                <p style="margin: 0; font-size: 14px; color: #475569;"><?= $esc($p->excerpt) ?></p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
