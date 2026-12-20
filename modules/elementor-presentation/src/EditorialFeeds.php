<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

/** One query definition for each five-item editorial feed. */
final class EditorialFeeds
{
    public const LIMIT = 5;

    public static function news(\WP_Query $query, bool $tradeShowsOnly = false): void
    {
        $query->set('post_type', 'sw_news');
        $query->set('post_status', 'publish');
        $query->set('posts_per_page', self::LIMIT);
        $query->set('orderby', ['date'=>'DESC', 'ID'=>'DESC']);
        $query->set('ignore_sticky_posts', true);
        $query->set('paged', 1);
        if ($tradeShowsOnly) {
            $query->set('tax_query', [['taxonomy'=>'sw_news_group','field'=>'slug','terms'=>['events']]]);
        }
    }

    public static function upcomingArgs(): array
    {
        return [
            'post_type'=>'sw_event', 'post_status'=>'publish', 'posts_per_page'=>self::LIMIT,
            'meta_key'=>'event_start_datetime', 'orderby'=>['meta_value'=>'ASC','ID'=>'ASC'],
            'paged'=>1, 'ignore_sticky_posts'=>true,
            'tax_query'=>[['taxonomy'=>'sw_event_type','field'=>'slug','terms'=>[NewsNavigation::TRADE_SHOW_TERM]]],
            'meta_query'=>[
                'relation'=>'AND',
                ['key'=>'event_end_datetime','value'=>current_time('mysql'),'compare'=>'>=','type'=>'DATETIME'],
                ['relation'=>'OR',
                    ['key'=>'event_status','compare'=>'NOT EXISTS'],
                    ['key'=>'event_status','value'=>['cancelled','postponed'],'compare'=>'NOT IN'],
                ],
            ],
        ];
    }

    public static function upcoming(\WP_Query $query): void
    {
        foreach (self::upcomingArgs() as $key=>$value) $query->set($key, $value);
    }

    public static function upcomingIds(): array
    {
        static $ids;
        return $ids ??= array_map('intval', \get_posts(self::upcomingArgs() + ['fields'=>'ids']));
    }
}
