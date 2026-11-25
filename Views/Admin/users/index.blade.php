<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>用户附件</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
    .usage-summary { background: #fff; border-radius: 6px; padding: 14px 18px; margin-bottom: 12px; display: flex; flex-wrap: wrap; gap: 28px; align-items: center; font-size: 13px; }
    .usage-summary .summary-item { display: flex; flex-direction: column; gap: 4px; }
    .usage-summary .summary-item .summary-label { color: #999; font-size: 12px; }
    .usage-summary .summary-item .summary-value { color: #16b777; font-size: 18px; font-weight: 600; line-height: 1.2; }
    .usage-summary .summary-item .summary-value.plain { color: #333; }
    .user-cell { display: flex; align-items: center; gap: 8px; }
    .user-cell .user-avatar { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; border: 1px solid #eee; background: #f5f5f5; }
    .user-cell .user-avatar-text { width: 30px; height: 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #e8f5e9; color: #16b777; font-weight: 600; font-size: 13px; }
    .user-cell .user-meta { text-align: left; overflow: hidden; line-height: 1.4; }
    .user-cell .user-meta .user-title { color: #333; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 150px; }
    .user-cell .user-meta .user-sub { color: #999; font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 150px; }
    .quota-source { display: inline-block; padding: 0 5px; border-radius: 3px; font-size: 11px; margin-left: 4px; vertical-align: 1px; }
    .quota-source.user { background: #e8f5e9; color: #16b777; }
    .quota-source.group { background: #e3f2fd; color: #2196f3; }
    .quota-source.default { background: #f5f5f5; color: #999; }
    .percent-wrap { display: flex; align-items: center; gap: 6px; }
    .percent-bar { flex: 1; min-width: 60px; height: 6px; background: #f0f0f0; border-radius: 3px; overflow: hidden; }
    .percent-bar .bar { height: 100%; background: #16b777; border-radius: 3px; }
    .percent-bar .bar.warn { background: #ffb800; }
    .percent-bar .bar.full { background: #ff5722; }
    .percent-text { color: #999; font-size: 12px; white-space: nowrap; }
    .used-over { color: #ff5722; font-weight: 600; }
    .quota-form-tip { padding: 0 0 12px; color: #999; font-size: 12px; line-height: 1.9; }
    .quota-form-body { padding: 16px 18px 4px; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding: 12px;">
    <div class="usage-summary">
        <div class="summary-item">
            <span class="summary-label">用户总数</span>
            <span class="summary-value plain" id="summaryUsers">{{ $summary['total_users'] }}</span>
        </div>
        <div class="summary-item">
            <span class="summary-label">有附件用户</span>
            <span class="summary-value plain" id="summaryUsersWithAtt">{{ $summary['users_with_attachment'] }}</span>
        </div>
        <div class="summary-item">
            <span class="summary-label">附件总数</span>
            <span class="summary-value plain" id="summaryAttCount">{{ $summary['attachment_count'] }}</span>
        </div>
        <div class="summary-item">
            <span class="summary-label" title="按磁盘上的物理文件去重统计；多个用户上传同一文件只算一份">实际占用空间</span>
            <span class="summary-value" id="summaryUsed">-</span>
        </div>
        <div class="summary-item" id="summarySharedItem" style="display:none;">
            <span class="summary-label" title="多个用户上传内容相同的文件时，物理文件共用一份所节省的空间">共享节省</span>
            <span class="summary-value plain" id="summaryShared">-</span>
        </div>
        <div class="summary-item">
            <span class="summary-label" title="各用户附件大小直接相加，即用户配额消耗总量">配额占用合计</span>
            <span class="summary-value plain" id="summaryLogical">-</span>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" action="" id="searchForm">
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <input type="text" name="keyword" placeholder="用户名/昵称/邮箱/手机" class="layui-input" autocomplete="off">
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:140px;">
                        <select name="group_id">
                            <option value="">全部用户组</option>
                            @foreach($groups as $group)
                            <option value="{{ $group->id }}">{{ $group->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:120px;">
                        <select name="status">
                            <option value="">全部状态</option>
                            <option value="1">启用</option>
                            <option value="0">禁用</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:130px;">
                        <select name="has_attachment">
                            <option value="">全部用户</option>
                            <option value="1">仅有附件</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:150px;">
                        <select name="sort">
                            <option value="">按ID倒序</option>
                            <option value="used_desc">按占用空间排序</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <button class="layui-btn layui-btn-sm" lay-submit lay-filter="useratt-query">
                        <i class="layui-icon layui-icon-search"></i> 查询
                    </button>
                    <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary" id="resetBtn">
                        <i class="layui-icon layui-icon-refresh"></i> 重置
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <table id="useratt-table" lay-filter="useratt-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="useratt-user-tpl">
@verbatim
    {{# var name = d.nickname || d.username || ('用户' + d.id); }}
    <div class="user-cell">
        {{# if(d.avatar) { }}
        <img src="{{ d.avatar }}" class="user-avatar" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
        <div class="user-avatar-text" style="display:none;">{{ name.charAt(0) }}</div>
        {{# } else { }}
        <div class="user-avatar-text">{{ name.charAt(0) }}</div>
        {{# } }}
        <div class="user-meta">
            <div class="user-title" title="{{ name }}">{{ name }}</div>
            <div class="user-sub">{{ d.username }}</div>
        </div>
    </div>
@endverbatim
</script>

<script type="text/html" id="useratt-used-tpl">
@verbatim
    <span class="{{ d.over_quota ? 'used-over' : '' }}">{{ d.used_mb }}MB</span>
@endverbatim
</script>

<script type="text/html" id="useratt-quota-tpl">
@verbatim
    {{# if(d.unlimited) { }}
    <span>不限</span>
    {{# } else { }}
    <span>{{ d.quota_mb }}MB</span>
    {{# } }}
    {{# if(d.quota_source === 'user') { }}
    <span class="quota-source user">专属</span>
    {{# } else if(d.quota_source === 'group') { }}
    <span class="quota-source group">用户组</span>
    {{# } else { }}
    <span class="quota-source default">默认</span>
    {{# } }}
@endverbatim
</script>

<script type="text/html" id="useratt-percent-tpl">
@verbatim
    {{# if(d.unlimited) { }}
    <span class="percent-text">—</span>
    {{# } else { }}
    <div class="percent-wrap">
        <div class="percent-bar"><div class="bar {{ d.used_percent >= 90 ? 'full' : (d.used_percent >= 70 ? 'warn' : '') }}" style="width:{{ d.used_percent }}%;"></div></div>
        <span class="percent-text {{ d.used_percent >= 90 ? 'used-over' : '' }}">{{ d.used_percent }}%</span>
    </div>
    {{# } }}
@endverbatim
</script>

<script type="text/html" id="useratt-status-tpl">
@verbatim
    {{# if(d.status === 1) { }}
    <span class="layui-badge layui-bg-green">启用</span>
    {{# } else { }}
    <span class="layui-badge layui-bg-gray">禁用</span>
    {{# } }}
@endverbatim
</script>

<script type="text/html" id="useratt-bar">
    <div class="layui-btn-container">
        <a class="layui-btn layui-btn-xs" lay-event="attachments" data-permission="cmspro.myattach.user_manage">附件</a>
        <a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="quota" data-permission="cmspro.myattach.user_manage">配额</a>
    </div>
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'layer'], function() {
    var table = layui.table;
    var form = layui.form;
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

    function formatBytes(bytes) {
        bytes = bytes || 0;
        if (bytes < 1024) return bytes + 'B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + 'KB';
        if (bytes < 1073741824) return (bytes / 1048576).toFixed(1) + 'MB';
        return (bytes / 1073741824).toFixed(2) + 'GB';
    }

    function renderSummary() {
        $.get('/api/admin/cmspro/myattach/summary', function(res) {
            if (res.code !== 0 || !res.data) return;
            applySummary(res.data);
        });
    }

    /**
     * 渲染顶部统计条
     *
     * 三个空间指标口径不同，勿互相替代：
     * - summaryUsed   实际占用空间：按物理文件去重，回答「磁盘到底占了多少」
     * - summaryLogical 配额占用合计：各用户记录 size 直接相加，即配额消耗总量
     * - summaryShared 共享节省：两者差额，多用户上传同一文件时物理文件共用所省下的空间
     */
    function applySummary(data) {
        $('#summaryUsers').text(data.total_users);
        $('#summaryUsersWithAtt').text(data.users_with_attachment);
        $('#summaryAttCount').text(data.attachment_count);
        $('#summaryUsed').text(formatBytes(data.physical_bytes || 0));
        $('#summaryLogical').text(formatBytes(data.used_bytes || 0));

        var sharedSaved = data.shared_saved_bytes || 0;
        if (sharedSaved > 0) {
            $('#summaryShared').text(formatBytes(sharedSaved));
            $('#summarySharedItem').show();
        } else {
            $('#summarySharedItem').hide();
        }
    }

    // 首屏由服务端直出，避免统计条闪烁；后续刷新走接口
    applySummary({
        total_users: {{ (int) $summary['total_users'] }},
        users_with_attachment: {{ (int) $summary['users_with_attachment'] }},
        attachment_count: {{ (int) $summary['attachment_count'] }},
        used_bytes: {{ (int) $summary['used_bytes'] }},
        physical_bytes: {{ (int) ($summary['physical_bytes'] ?? 0) }},
        shared_saved_bytes: {{ (int) ($summary['shared_saved_bytes'] ?? 0) }}
    });

    var cols = [[
        { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
        { title: '用户', field: 'username', align: 'left', minWidth: 180, templet: '#useratt-user-tpl' },
        { title: '用户组', field: 'group_name', align: 'center', width: 110, templet: function(d) { return d.group_name || '-'; } },
        { title: '已用空间', field: 'used_bytes', align: 'center', width: 110, sort: true, templet: '#useratt-used-tpl' },
        { title: '空间配额', field: 'quota_mb', align: 'center', width: 140, templet: '#useratt-quota-tpl' },
        { title: '使用率', field: 'used_percent', align: 'center', width: 150, templet: '#useratt-percent-tpl' },
        { title: '附件数', field: 'attachment_count', align: 'center', width: 90 },
        { title: '最近上传', field: 'last_upload_time', align: 'center', width: 160, templet: function(d) { return d.last_upload_time || '-'; } },
        { title: '注册时间', field: 'register_time', align: 'center', width: 160 },
        { title: '状态', field: 'status', align: 'center', width: 80, templet: '#useratt-status-tpl' },
        { title: '操作', toolbar: '#useratt-bar', align: 'center', width: 150, fixed: 'right' }
    ]];

    table.render({
        elem: '#useratt-table',
        url: '/api/admin/cmspro/myattach/users',
        request: { pageName: 'page', limitName: 'per_page' },
        // 接口返回 {code, message, data:{items, pagination}} 信封，需适配为 layui 的 {code, msg, count, data}
        // 否则 layui 会把 data 对象的 items/pagination 两个 key 当成两行数据，行内字段全部渲染为 undefined
        parseData: function(res) {
            return {
                "code": res.code === 0 ? 0 : 1,
                "msg": res.message || "",
                "count": res.data && res.data.pagination ? res.data.pagination.total : 0,
                "data": res.data && res.data.items ? res.data.items : []
            };
        },
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: cols,
        skin: false,
        defaultToolbar: [{ title: '刷新', layEvent: 'refresh', icon: 'layui-icon-refresh' }, 'filter', 'exports'],
        done: function() {
            // 权限脚本注入后隐藏无权限的操作按钮（iframe 子页面不继承父页 window）
            $('#useratt-table').next().find('[data-permission]').each(function() {
                if (!window.hasPermission || !window.hasPermission($(this).data('permission'))) {
                    $(this).hide();
                }
            });
        }
    });

    form.on('submit(useratt-query)', function(data) {
        table.reload('useratt-table', { where: data.field, page: { curr: 1 } });
        renderSummary();
        return false;
    });

    $('#resetBtn').on('click', function() {
        setTimeout(function() {
            table.reload('useratt-table', { where: {}, page: { curr: 1 } });
            renderSummary();
        }, 50);
    });

    table.on('toolbar(useratt-table)', function(obj) {
        if (obj.event === 'refresh') {
            table.reload('useratt-table');
            renderSummary();
        }
    });

    table.on('tool(useratt-table)', function(obj) {
        var d = obj.data;
        if (!window.hasPermission || !window.hasPermission('cmspro.myattach.user_manage')) {
            layer.msg('无访问权限', { icon: 2 });
            return;
        }
        if (obj.event === 'attachments') openAttachments(d);
        else if (obj.event === 'quota') openQuotaForm(d);
    });

    function openAttachments(d) {
        layer.open({
            type: 2,
            title: '用户附件 - ' + (d.nickname || d.username),
            area: ['96%', '94%'],
            maxmin: true,
            content: '/admin/cmspro/myattach/users/' + d.id + '/attachments',
            end: function() {
                table.reload('useratt-table');
                renderSummary();
            }
        });
    }

    function openQuotaForm(d) {
        var name = d.nickname || d.username;
        var currentOverride = d.quota_source === 'user' ? d.quota_mb : '';
        var html = ''
            + '<div class="quota-form-body">'
            + '<div class="quota-form-tip">'
            + '当前用户：<strong>' + name + '</strong>（' + d.username + '）<br>'
            + '当前有效配额：<strong>' + (d.unlimited ? '不限' : d.quota_mb + 'MB') + '</strong>，'
            + '来源：' + (d.quota_source === 'user' ? '用户专属配额' : (d.quota_source === 'group' ? '用户组配额' : '默认配额')) + '<br>'
            + '填 <strong>0</strong> 表示不限空间；<strong>留空</strong>表示移除专属配额、回落到用户组配额。'
            + '</div>'
            + '<input type="number" min="0" step="1" class="layui-input" id="userQuotaInput" '
            + 'value="' + currentOverride + '" placeholder="留空表示跟随用户组配额">'
            + '</div>';

        layer.open({
            type: 1,
            title: '设置专属配额',
            area: ['420px', 'auto'],
            content: html,
            btn: ['保存', '取消'],
            yes: function(index, layero) {
                var raw = $.trim($(layero).find('#userQuotaInput').val());
                var payload = { quota_mb: raw === '' ? null : parseInt(raw, 10) };
                if (raw !== '' && (isNaN(payload.quota_mb) || payload.quota_mb < 0)) {
                    layer.msg('配额必须为不小于 0 的整数', { icon: 2 });
                    return;
                }

                var loadIdx = layer.load(2);
                $.ajax({
                    url: '/api/admin/cmspro/myattach/users/' + d.id + '/quota',
                    type: 'PUT',
                    dataType: 'json',
                    contentType: 'application/json',
                    data: JSON.stringify(payload),
                    success: function(res) {
                        layer.close(loadIdx);
                        if (res.code === 0) {
                            layer.close(index);
                            layer.msg(res.message || '保存成功', { icon: 1, time: 1200 });
                            // 仅影响当前行 → 用本地缓存数据更新当前行，不重新请求、不跳滚动
                            updateRowQuota(d.id, res.data.quota_mb, res.data.quota_source);
                        } else {
                            layer.msg(res.message || '保存失败', { icon: 2 });
                        }
                    },
                    error: function(jqXHR) {
                        layer.close(loadIdx);
                        if (jqXHR.status === 401) return;
                        var msg = '请求失败';
                        try {
                            var res = JSON.parse(jqXHR.responseText);
                            if (res.message) msg = res.message;
                        } catch (e) {}
                        layer.msg(msg, { icon: 2 });
                    }
                });
            }
        });
    }

    /**
     * 配额保存成功后无感知更新当前行（不整表刷新，保持滚动位置与筛选状态）
     */
    function updateRowQuota(userId, quotaMb, quotaSource) {
        var cache = table.cache['useratt-table'] || [];
        var rowData = null;
        var rowIndex = -1;
        for (var i = 0; i < cache.length; i++) {
            if (String(cache[i].id) === String(userId)) { rowData = cache[i]; rowIndex = i; break; }
        }
        if (!rowData) return;

        var usedBytes = rowData.used_bytes || 0;
        var quotaBytes = quotaMb * 1024 * 1024;

        rowData.quota_mb = quotaMb;
        rowData.quota_source = quotaSource;
        rowData.unlimited = quotaMb === 0;
        rowData.used_percent = quotaMb === 0 ? null : Math.min(100, Math.round(usedBytes / quotaBytes * 1000) / 10);
        rowData.over_quota = quotaMb !== 0 && usedBytes > quotaBytes;

        table.updateRow('useratt-table', { index: rowIndex, data: rowData });
    }
});
</script>
</body>
</html>