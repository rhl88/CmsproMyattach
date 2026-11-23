<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>附件配额</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
    .quota-tip { padding: 10px 14px; margin-bottom: 12px; background: #f0f7ff; border: 1px solid #d6e8fc; border-radius: 4px; color: #555; font-size: 13px; line-height: 1.8; }
    .quota-tip i { color: #1e9fff; margin-right: 4px; }
    .quota-table { width: 100%; background: #fff; }
    .quota-table th, .quota-table td { padding: 10px 14px; border-bottom: 1px solid #f0f0f0; font-size: 13px; text-align: left; }
    .quota-table th { background: #fafafa; color: #666; font-weight: 600; }
    .quota-table tr:hover td { background: #fafafa; }
    .quota-table .quota-input { width: 160px; }
    .quota-table .group-code { color: #999; font-size: 12px; }
    .group-tag { display: inline-block; padding: 1px 8px; border-radius: 3px; font-size: 12px; }
    .group-tag.default { background: #fff3e0; color: #ff9800; }
    .group-tag.enabled { background: #e8f5e9; color: #4caf50; }
    .group-tag.disabled { background: #f5f5f5; color: #999; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding: 12px;">
    <div class="layui-card">
        <div class="layui-card-header"><i class="fa fa-database"></i> 附件配额</div>
        <div class="layui-card-body">
            <div class="quota-tip">
                <i class="fa fa-info-circle"></i>
                配额约束<strong>前台用户</strong>上传的附件空间用量（后台管理员上传不受限）。
                用户组未单独设置时使用<strong>默认配额</strong>；填 <strong>0</strong> 表示不限空间；输入框留空表示该组跟随默认配额。
                用户用量按其上传的附件大小累计，删除附件即释放空间。单个用户的专属配额请在「用户附件」页设置，优先级高于用户组配额。
            </div>

            <form class="layui-form" id="quotaForm" lay-filter="quotaForm">
                <table class="quota-table">
                    <thead>
                        <tr>
                            <th style="width:60px;">ID</th>
                            <th>组名</th>
                            <th>标识</th>
                            <th style="width:90px;">属性</th>
                            <th style="width:180px;">空间配额（MB）</th>
                            <th>描述</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>-</td>
                            <td><strong>默认配额</strong></td>
                            <td class="group-code">default</td>
                            <td><span class="group-tag default">兜底</span></td>
                            <td>
                                <input type="number" name="default_quota_mb" min="0" step="1"
                                       value="{{ $defaultQuotaMb ?? 100 }}"
                                       class="layui-input quota-input" placeholder="如 100，0 表示不限">
                            </td>
                            <td style="color:#999;">未单独设置配额的用户组统一使用</td>
                        </tr>
                        @forelse($groups as $group)
                        <tr>
                            <td>{{ $group['id'] }}</td>
                            <td>{{ $group['name'] }}</td>
                            <td class="group-code">{{ $group['code'] }}</td>
                            <td>
                                @if($group['is_default'] === 1)
                                    <span class="group-tag default">默认组</span>
                                @endif
                                @if($group['status'] === 1)
                                    <span class="group-tag enabled">启用</span>
                                @else
                                    <span class="group-tag disabled">禁用</span>
                                @endif
                            </td>
                            <td>
                                <input type="number" name="quota_{{ $group['id'] }}" min="0" step="1"
                                       value="{{ $group['quota_mb'] }}"
                                       class="layui-input quota-input" placeholder="跟随默认配额">
                            </td>
                            <td style="color:#999;">{{ $group['description'] ?: '-' }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" style="text-align:center;color:#999;padding:24px;">暂无用户组数据</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>

                <div style="padding: 16px 0 4px;">
                    <button type="button" class="layui-btn" id="saveQuotasBtn" data-permission="cmspro.myattach.manage">
                        <i class="layui-icon layui-icon-ok"></i> 保存配额
                    </button>
                    <button type="button" class="layui-btn layui-btn-primary" id="reloadBtn">
                        <i class="layui-icon layui-icon-refresh"></i> 重置
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'jquery'], function() {
    var $ = layui.jquery;
    var layer = layui.layer;

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function() {
                layer.msg('登录已过期，请重新登录', {icon: 2, time: 1500}, function() {
                    window.location.href = '/admin/login?redirect=' + encodeURIComponent(window.location.pathname + window.location.search);
                });
            }
        }
    });

    var collectPayload = function() {
        var payload = { default_quota_mb: 0, quotas: [] };

        var defaultVal = $('input[name="default_quota_mb"]').val();
        payload.default_quota_mb = defaultVal === '' ? 0 : parseInt(defaultVal, 10);
        if (isNaN(payload.default_quota_mb) || payload.default_quota_mb < 0) payload.default_quota_mb = 0;

        // 遍历各用户组配额输入框：有值则作为覆盖项提交，留空则提交 null（移除覆盖、跟随默认）
        $('#quotaForm input[name^="quota_"]').each(function() {
            var groupId = parseInt($(this).attr('name').replace('quota_', ''), 10);
            if (isNaN(groupId) || groupId <= 0) return;
            var raw = $(this).val();
            var value = raw === '' ? null : parseInt(raw, 10);
            if (value !== null && (isNaN(value) || value < 0)) value = 0;
            payload.quotas.push({ group_id: groupId, quota_mb: value });
        });

        return payload;
    };

    // 权限脚本注入后隐藏无权限的操作按钮（iframe 子页面不继承父页 window，需本页自行判断）
    $('#saveQuotasBtn[data-permission]').each(function() {
        if (!window.hasPermission || !window.hasPermission($(this).data('permission'))) {
            $(this).hide();
        }
    });

    $('#saveQuotasBtn').on('click', function() {
        // 防重复提交：保存进行中时拦截再次点击（验收条目 I9）
        var $btn = $(this);
        if ($btn.data('saving')) return;
        $btn.data('saving', true).addClass('layui-btn-disabled');

        var loadIdx = layer.load(2);
        $.ajax({
            url: '/api/admin/cmspro/myattach/quotas',
            type: 'PUT',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(collectPayload()),
            success: function(res) {
                $btn.data('saving', false).removeClass('layui-btn-disabled');
                layer.close(loadIdx);
                if (res.code === 0) {
                    layer.msg('配额保存成功', { icon: 1, time: 1200 });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2 });
                }
            },
            error: function(jqXHR) {
                $btn.data('saving', false).removeClass('layui-btn-disabled');
                layer.close(loadIdx);
                // 401 由全局 statusCode 统一提示并跳转，此处提前返回避免重复弹窗（验收条目 I5）
                if (jqXHR.status === 401) return;
                var msg = '请求失败';
                try {
                    var res = JSON.parse(jqXHR.responseText);
                    if (res.message) msg = res.message;
                } catch (e) {}
                layer.msg(msg, { icon: 2 });
            }
        });
    });

    $('#reloadBtn').on('click', function() {
        window.location.reload();
    });
});
</script>
</body>
</html>
