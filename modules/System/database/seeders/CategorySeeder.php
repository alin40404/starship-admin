<?php

namespace Modules\System\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\System\App\Models\Category;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['id' => 1, 'parent_id' => 0, 'type' => 'page', 'name' => '官方新闻', 'en' => 'Official News', 'slug' => 'news', 'sort' => 1],
            ['id' => 2, 'parent_id' => 0, 'type' => 'page', 'name' => '移动应用', 'en' => 'Mobile Apps', 'slug' => 'mobileapp', 'sort' => 2],
            ['id' => 3, 'parent_id' => 2, 'type' => 'page', 'name' => '微信公众号', 'en' => 'WeChat Official Account', 'slug' => 'wechatpublic', 'sort' => 3],
            ['id' => 4, 'parent_id' => 2, 'type' => 'page', 'name' => 'Android开发', 'en' => 'Android Development', 'slug' => 'android', 'sort' => 4],
            ['id' => 5, 'parent_id' => 0, 'type' => 'page', 'name' => '软件产品', 'en' => 'Software Products', 'slug' => 'software', 'sort' => 5],
            ['id' => 6, 'parent_id' => 5, 'type' => 'page', 'name' => '网站建站', 'en' => 'Websites', 'slug' => 'website', 'sort' => 6],
            ['id' => 7, 'parent_id' => 5, 'type' => 'page', 'name' => '企业管理软件', 'en' => 'Enterprise Software', 'slug' => 'company', 'sort' => 7],
            ['id' => 8, 'parent_id' => 6, 'type' => 'page', 'name' => 'PC端', 'en' => 'Desktop Web', 'slug' => 'website-pc', 'sort' => 8],
            ['id' => 9, 'parent_id' => 6, 'type' => 'page', 'name' => '移动端', 'en' => 'Mobile Web', 'slug' => 'website-mobile', 'sort' => 9],
            ['id' => 10, 'parent_id' => 7, 'type' => 'page', 'name' => 'CRM系统', 'en' => 'CRM System', 'slug' => 'company-crm', 'sort' => 10],
            ['id' => 11, 'parent_id' => 7, 'type' => 'page', 'name' => 'SASS平台软件', 'en' => 'SaaS Platform', 'slug' => 'company-sass', 'sort' => 11],
            ['id' => 12, 'parent_id' => 0, 'type' => 'test', 'name' => '测试1', 'en' => 'Test 1', 'slug' => 'test1', 'sort' => 12],
            ['id' => 13, 'parent_id' => 0, 'type' => 'test', 'name' => '测试2', 'en' => 'Test 2', 'slug' => 'test2', 'sort' => 13],
        ];

        $enBySlug = [];
        foreach ($rows as $row) {
            $enBySlug[$row['slug']] = $row['en'];
        }

        // 已有分类数据时，仅对 i18n 为空的历史记录安全补全默认译文，不覆盖用户修改
        if (Category::query()->exists()) {
            Category::query()
                ->whereNull('i18n')
                ->get()
                ->each(function (Category $category) use ($enBySlug): void {
                    $nameMap = ['zh-CN' => (string) $category->name];
                    if (isset($enBySlug[$category->slug])) {
                        $nameMap['en-US'] = $enBySlug[$category->slug];
                    }
                    $keywordsMap = trim((string) $category->keywords) !== ''
                        ? ['zh-CN' => trim((string) $category->keywords)]
                        : [];
                    $descriptionMap = trim((string) $category->description) !== ''
                        ? ['zh-CN' => trim((string) $category->description)]
                        : [];

                    $category->updateQuietly([
                        'i18n' => [
                            'name' => $nameMap,
                            'keywords' => $keywordsMap,
                            'description' => $descriptionMap,
                        ],
                    ]);
                });

            return;
        }

        foreach ($rows as $row) {
            Category::query()->updateOrCreate(
                ['id' => $row['id']],
                [
                    'parent_id' => $row['parent_id'],
                    'type' => $row['type'],
                    'name' => $row['name'],
                    'slug' => $row['slug'],
                    'image' => asset('assets/img/category-default.svg'),
                    'keywords' => '',
                    'description' => '',
                    'i18n' => [
                        'name' => [
                            'zh-CN' => $row['name'],
                            'en-US' => $row['en'],
                        ],
                        'keywords' => [],
                        'description' => [],
                    ],
                    'sort' => $row['sort'],
                    'status' => 'normal',
                ],
            );
        }
    }
}
