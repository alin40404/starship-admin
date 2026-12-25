<?php

namespace Modules\System\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\System\App\Models\Setting;
use Modules\System\App\Support\SiteConfig;

class ConfigSeeder extends Seeder
{
    public function run(): void
    {

        $siteConfigs = [
            [
                'key' => 'site.name',
                'name' => '系统名称',
                'value' => (string) env('APP_NAME', 'Starship Admin'),
                'group_name' => 'basic',
                'type' => 'string',
                'sort' => 10,
                'remark' => '后台左上角及浏览器标题展示名称',
            ],
            [
                'key' => 'site.subtitle',
                'name' => '系统副标题',
                'value' => '',
                'group_name' => 'basic',
                'type' => 'string',
                'sort' => 15,
                'remark' => '登录页及侧栏品牌区副标题，留空则不展示',
            ],
            [
                'key' => 'site.logo',
                'name' => '系统 Logo',
                'value' => '/logo.png',
                'group_name' => 'basic',
                'type' => 'string',
                'sort' => 20,
                'remark' => '建议尺寸 128×128，留空则使用默认图标',
            ],
            [
                'key' => 'site.favicon',
                'name' => '站点图标',
                'value' => '',
                'group_name' => 'basic',
                'type' => 'string',
                'sort' => 25,
                'remark' => '浏览器标签页图标，统一写入 /storage/uploads/favicon.ico；修改 Logo 时自动生成；留空则恢复默认',
            ],
            [
                'key' => 'site.beian',
                'name' => '备案号',
                'value' => '',
                'group_name' => 'basic',
                'type' => 'string',
                'sort' => 30,
                'remark' => '网站 ICP 备案号，如：粤ICP备15000000号-1',
            ],
            [
                'key' => 'site.version',
                'name' => '版本号',
                'value' => '1.0.0',
                'group_name' => 'basic',
                'type' => 'string',
                'sort' => 50,
                'remark' => '当前业务系统版本号，如：1.0.0',
            ],
            [
                'key' => 'site.timezone',
                'name' => '时区',
                'value' => 'Asia/Shanghai',
                'group_name' => 'basic',
                'type' => 'select',
                'sort' => 60,
                'remark' => '管理端默认展示时区；数据库存 UTC，由前端按此时区格式化；请在字典 site_timezone 中维护选项',
            ],
            [
                'key' => 'site.forbidden_ip',
                'name' => '临时封禁 IP',
                'value' => '',
                'group_name' => 'basic',
                'type' => 'text',
                'sort' => 85,
                'remark' => '管理端临时应急封禁，一行一条精确匹配；长期封禁请在服务器或防火墙处理',
            ],
            [
                'key' => 'site.fixed_page',
                'name' => '默认主页',
                'value' => '/dashboard/console',
                'group_name' => 'basic',
                'type' => 'select',
                'sort' => 80,
                'remark' => '登录后默认打开的菜单路由',
            ],
            [
                'key' => 'sms.enabled',
                'name' => '启用短信',
                'value' => '0',
                'group_name' => 'sms',
                'type' => 'bool',
                'sort' => 10,
                'remark' => '关闭后系统将不发送短信通知',
            ],
            [
                'key' => 'sms.provider',
                'name' => '短信服务商',
                'value' => 'aliyun',
                'group_name' => 'sms',
                'type' => 'select',
                'sort' => 20,
                'remark' => '选择已接入的短信平台',
            ],
            [
                'key' => 'sms.access_key',
                'name' => 'AccessKey ID',
                'value' => '',
                'group_name' => 'sms',
                'type' => 'string',
                'sort' => 30,
                'remark' => '云厂商控制台获取的 AccessKey ID',
            ],
            [
                'key' => 'sms.secret_key',
                'name' => 'AccessKey Secret',
                'value' => '',
                'group_name' => 'sms',
                'type' => 'string',
                'sort' => 40,
                'remark' => '云厂商控制台获取的 AccessKey Secret',
            ],
            [
                'key' => 'sms.sign_name',
                'name' => '短信签名',
                'value' => '',
                'group_name' => 'sms',
                'type' => 'string',
                'sort' => 50,
                'remark' => '已在短信平台审核通过的签名名称',
            ],
            [
                'key' => 'sms.template_code',
                'name' => '默认模板 ID',
                'value' => '',
                'group_name' => 'sms',
                'type' => 'string',
                'sort' => 60,
                'remark' => '验证码等场景的默认短信模板编号',
            ],
            [
                'key' => 'sms.app_id',
                'name' => '应用/通道 ID',
                'value' => '',
                'group_name' => 'sms',
                'type' => 'string',
                'sort' => 65,
                'remark' => '腾讯云填 SdkAppId，华为云填短信通道号 sender',
            ],
            [
                'key' => 'sms.region',
                'name' => '接入地域',
                'value' => 'cn-hangzhou',
                'group_name' => 'sms',
                'type' => 'string',
                'sort' => 70,
                'remark' => '如 cn-hangzhou、ap-guangzhou',
            ],
            [
                'key' => 'inbox.enabled',
                'name' => '启用站内信',
                'value' => '1',
                'group_name' => 'inbox',
                'type' => 'bool',
                'sort' => 10,
                'remark' => '关闭后不再写入新的站内消息',
            ],
            [
                'key' => 'inbox.retention_days',
                'name' => '消息保留天数',
                'value' => '0',
                'group_name' => 'inbox',
                'type' => 'number',
                'sort' => 20,
                'remark' => '0 表示永久保留，过期消息将被清理',
            ],
            [
                'key' => 'inbox.page_size',
                'name' => '列表每页条数',
                'value' => '20',
                'group_name' => 'inbox',
                'type' => 'number',
                'sort' => 30,
                'remark' => '消息中心列表默认分页大小',
            ],
            [
                'key' => 'inbox.category_notice',
                'name' => '通知',
                'value' => '1',
                'group_name' => 'inbox',
                'type' => 'bool',
                'sort' => 40,
                'remark' => '是否在消息中心展示通知类消息',
            ],
            [
                'key' => 'inbox.category_approval',
                'name' => '审批',
                'value' => '1',
                'group_name' => 'inbox',
                'type' => 'bool',
                'sort' => 50,
                'remark' => '是否在消息中心展示审批类消息',
            ],
            [
                'key' => 'inbox.category_task',
                'name' => '待办',
                'value' => '1',
                'group_name' => 'inbox',
                'type' => 'bool',
                'sort' => 60,
                'remark' => '是否在消息中心展示待办类消息',
            ],
            [
                'key' => 'inbox.category_crm',
                'name' => '客户',
                'value' => '1',
                'group_name' => 'inbox',
                'type' => 'bool',
                'sort' => 70,
                'remark' => '是否在消息中心展示客户类消息',
            ],
            [
                'key' => 'inbox.category_alert',
                'name' => '安全',
                'value' => '1',
                'group_name' => 'inbox',
                'type' => 'bool',
                'sort' => 80,
                'remark' => '是否在消息中心展示安全类消息',
            ],
            [
                'key' => 'mail.type',
                'name' => '邮件发送方式',
                'value' => '1',
                'group_name' => 'email',
                'type' => 'select',
                'sort' => 10,
                'remark' => '目前支持 SMTP',
            ],
            [
                'key' => 'mail.smtp_host',
                'name' => 'SMTP 服务器',
                'value' => 'smtp.qq.com',
                'group_name' => 'email',
                'type' => 'string',
                'sort' => 20,
                'remark' => '错误的配置可能导致邮件发送超时',
            ],
            [
                'key' => 'mail.smtp_port',
                'name' => 'SMTP 端口',
                'value' => '465',
                'group_name' => 'email',
                'type' => 'string',
                'sort' => 30,
                'remark' => '不加密默认 25，SSL 默认 465，TLS 默认 587',
            ],
            [
                'key' => 'mail.smtp_user',
                'name' => 'SMTP 用户名',
                'value' => '',
                'group_name' => 'email',
                'type' => 'string',
                'sort' => 40,
                'remark' => '填写完整邮箱账号',
            ],
            [
                'key' => 'mail.smtp_pass',
                'name' => 'SMTP 密码',
                'value' => '',
                'group_name' => 'email',
                'type' => 'string',
                'sort' => 50,
                'remark' => '邮箱密码或 SMTP 授权码',
            ],
            [
                'key' => 'mail.verify_type',
                'name' => 'SMTP 验证方式',
                'value' => '2',
                'group_name' => 'email',
                'type' => 'select',
                'sort' => 60,
                'remark' => '推荐使用 SSL',
            ],
            [
                'key' => 'mail.from',
                'name' => '发件人邮箱',
                'value' => '',
                'group_name' => 'email',
                'type' => 'string',
                'sort' => 70,
                'remark' => '系统邮件的发件地址',
            ],
            [
                'key' => 'app.storage.driver',
                'name' => '默认存储驱动',
                'value' => 'public',
                'group_name' => 'storage',
                'type' => 'select',
                'sort' => 10,
                'remark' => '附件上传默认使用的存储磁盘，公共存储可通过 /storage 访问',
            ],
            [
                'key' => 'app.upload.max_size',
                'name' => '上传大小上限',
                'value' => '200',
                'group_name' => 'storage',
                'type' => 'number',
                'sort' => 20,
                'remark' => '单文件上传最大体积（MB）',
            ],
            [
                'key' => 'app.upload.allowed_ext',
                'name' => '允许上传扩展名',
                'value' => '["jpg","jpeg","png","gif","webp","pdf","doc","docx","xls","xlsx","zip"]',
                'group_name' => 'storage',
                'type' => 'json',
                'sort' => 30,
                'remark' => 'JSON 数组，列出允许上传的文件扩展名',
            ],
            [
                'key' => 'storage.public_url',
                'name' => '公共访问地址',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 40,
                'remark' => '附件访问根地址；CDN 填加速域名，留空默认 APP_URL/storage',
            ],
            [
                'key' => 'storage.oss.access_key',
                'name' => 'OSS AccessKey ID',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 110,
                'remark' => '选择阿里云 OSS 驱动时填写',
            ],
            [
                'key' => 'storage.oss.secret_key',
                'name' => 'OSS AccessKey Secret',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 120,
                'remark' => '选择阿里云 OSS 驱动时填写',
            ],
            [
                'key' => 'storage.oss.bucket',
                'name' => 'OSS Bucket',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 130,
                'remark' => '对象存储 Bucket 名称',
            ],
            [
                'key' => 'storage.oss.endpoint',
                'name' => 'OSS Endpoint',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 140,
                'remark' => '如 oss-cn-hangzhou.aliyuncs.com，留空则按地域自动生成',
            ],
            [
                'key' => 'storage.oss.region',
                'name' => 'OSS 地域',
                'value' => 'cn-hangzhou',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 150,
                'remark' => '如 cn-hangzhou、cn-beijing',
            ],
            [
                'key' => 'storage.cos.secret_id',
                'name' => 'COS SecretId',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 210,
                'remark' => '选择腾讯云 COS 驱动时填写',
            ],
            [
                'key' => 'storage.cos.secret_key',
                'name' => 'COS SecretKey',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 220,
                'remark' => '选择腾讯云 COS 驱动时填写',
            ],
            [
                'key' => 'storage.cos.bucket',
                'name' => 'COS Bucket',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 230,
                'remark' => '对象存储 Bucket 名称',
            ],
            [
                'key' => 'storage.cos.region',
                'name' => 'COS 地域',
                'value' => 'ap-guangzhou',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 240,
                'remark' => '如 ap-guangzhou、ap-shanghai',
            ],
            [
                'key' => 'storage.cos.endpoint',
                'name' => 'COS Endpoint',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 250,
                'remark' => '留空则按地域自动生成，如 cos.ap-guangzhou.myqcloud.com',
            ],
            [
                'key' => 'storage.s3.access_key',
                'name' => 'S3 Access Key',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 310,
                'remark' => '选择 AWS S3 或 S3 兼容存储时填写',
            ],
            [
                'key' => 'storage.s3.secret_key',
                'name' => 'S3 Secret Key',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 320,
                'remark' => '选择 AWS S3 或 S3 兼容存储时填写',
            ],
            [
                'key' => 'storage.s3.bucket',
                'name' => 'S3 Bucket',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 330,
                'remark' => '对象存储 Bucket 名称',
            ],
            [
                'key' => 'storage.s3.region',
                'name' => 'S3 地域',
                'value' => 'us-east-1',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 340,
                'remark' => 'AWS 区域标识，如 us-east-1、ap-southeast-1',
            ],
            [
                'key' => 'storage.s3.endpoint',
                'name' => 'S3 Endpoint',
                'value' => '',
                'group_name' => 'storage',
                'type' => 'string',
                'sort' => 350,
                'remark' => 'AWS 可留空；MinIO 等 S3 兼容存储填写完整地址',
            ],
        ];

        foreach ($siteConfigs as $config) {
            $this->seedSetting($config);
        }

        Setting::query()->where('key', 'site.name')->update(['group_name' => 'basic']);

        $runtimeParams = [
            [
                'key' => 'admin.page_size',
                'name' => '默认分页大小',
                'value' => '20',
                'group_name' => 'param',
                'type' => 'number',
                'sort' => 10,
                'remark' => '管理端列表默认每页条数',
            ],
            [
                'key' => 'admin.attachment.flow_page_size',
                'name' => '流式视图分页大小',
                'value' => '50',
                'group_name' => 'param',
                'type' => 'number',
                'sort' => 15,
                'remark' => '附件流式视图每页默认加载条数',
            ],
            [
                'key' => 'admin.api.timeout',
                'name' => '接口超时时间',
                'value' => '30',
                'group_name' => 'param',
                'type' => 'number',
                'sort' => 20,
                'remark' => '管理端 HTTP 请求超时时间（秒）',
            ],
            [
                'key' => 'admin.jwt.ttl',
                'name' => '登录空闲超时',
                'value' => '120',
                'group_name' => 'param',
                'type' => 'number',
                'sort' => 30,
                'remark' => '管理员 Token 空闲超时（分钟）；有 API 请求时自动续期，长时间无操作后需重新登录',
            ],
            [
                'key' => 'admin.login.captcha',
                'name' => '登录验证码',
                'value' => 'false',
                'group_name' => 'param',
                'type' => 'bool',
                'sort' => 40,
                'remark' => '管理端登录页是否启用图形验证码',
            ],
            [
                'key' => 'admin.login.code',
                'name' => '手机号登录',
                'value' => 'false',
                'group_name' => 'param',
                'type' => 'bool',
                'sort' => 41,
                'remark' => '登录页是否显示手机号验证码登录入口',
            ],
            [
                'key' => 'admin.login.qrcode',
                'name' => '扫码登录',
                'value' => 'false',
                'group_name' => 'param',
                'type' => 'bool',
                'sort' => 42,
                'remark' => '登录页是否显示扫码登录入口',
            ],
            [
                'key' => 'admin.login.forget_password',
                'name' => '忘记密码',
                'value' => 'true',
                'group_name' => 'param',
                'type' => 'bool',
                'sort' => 43,
                'remark' => '登录页是否显示忘记密码链接',
            ],
            [
                'key' => 'admin.login.register',
                'name' => '注册入口',
                'value' => 'false',
                'group_name' => 'param',
                'type' => 'bool',
                'sort' => 44,
                'remark' => '登录页是否显示注册账号入口',
            ],
            [
                'key' => 'admin.login.third_party',
                'name' => '第三方登录',
                'value' => 'false',
                'group_name' => 'param',
                'type' => 'bool',
                'sort' => 45,
                'remark' => '登录页是否显示微信/GitHub 等第三方登录入口',
            ],
            [
                'key' => 'admin.login.lockout_tiers',
                'name' => '登录失败锁定阶梯',
                'value' => '[{"attempts":5,"minutes":15},{"attempts":10,"minutes":45},{"attempts":20,"minutes":1440}]',
                'group_name' => 'param',
                'type' => 'json',
                'sort' => 46,
                'remark' => '密码登录失败阶梯锁定（IP+登录账号，支持用户名或邮箱，同一管理员按用户名统一计数）；attempts 为累计失败次数，minutes 为锁定时长（分钟），attempts 须递增；[] 表示关闭',
            ],
            [
                'key' => 'admin.maintenance',
                'name' => '维护模式',
                'value' => 'false',
                'group_name' => 'param',
                'type' => 'bool',
                'sort' => 50,
                'remark' => '开启后普通管理员无法访问管理端',
            ],
        ];

        foreach ($runtimeParams as $config) {
            $this->seedSetting($config);
        }

        $this->migrateLegacyCdnUrl();
    }

    /**
     * 废弃 site.cdn_url：值迁移至 storage.public_url 后删除旧项。
     */
    private function migrateLegacyCdnUrl(): void
    {
        $legacy = Setting::query()->where('key', 'site.cdn_url')->first();
        if ($legacy === null) {
            return;
        }

        $cdnValue = trim((string) $legacy->value);
        if ($cdnValue !== '') {
            $publicUrl = Setting::query()->where('key', 'storage.public_url')->first();
            if ($publicUrl !== null && trim((string) $publicUrl->value) === '') {
                $publicUrl->update(['value' => $cdnValue]);
            }
        }

        $legacy->delete();
    }

    /**
     * 初始化配置项：不存在时写入默认值；已存在时仅同步元数据，不覆盖用户已保存的 value。
     *
     * @param  array{key: string, name: string, value: string, group_name: string, type: string, sort: int, remark: string}  $definition
     */
    private function seedSetting(array $definition): void
    {
        $key = $definition['key'];
        unset($definition['key']);

        $existing = Setting::query()->where('key', $key)->first();
        if ($existing === null) {
            Setting::query()->create(array_merge(['key' => $key], $definition));

            return;
        }

        $existing->update(collect($definition)->except('value')->all());
    }
}
