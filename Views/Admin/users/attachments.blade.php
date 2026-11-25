<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>用户附件明细</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
    .usage-bar { background: #fff; border-radius: 6px; padding: 12px 16px; margin-bottom: 12px; display: flex; flex-wrap: wrap; gap: 18px; align-items: center; font-size: 13px; }
    .usage-bar .usage-item { display: flex; align-items: center; gap: 6px; color: #666; }
    .usage-bar .usage-item .usage-value { color: #16b777; font-weight: 600; }
    .usage-bar .usage-progress { flex: 1; min-width: 180px; max-width: 380px; height: 8px; background: #f0f0f0; border-radius: 4px; overflow: hidden; }
    .usage-bar .usage-progress .bar { height: 100%; background: #16b777; border-radius: 4px; transition: width .3s; }
    .usage-bar .usage-progress .bar.warn { background: #ffb800; }
    .usage-bar .usage-progress .bar.full { background: #ff5722; }
    .quota-source { display: inline-block; padding: 0 5px; border-radius: 3px; font-size: 11px; margin-left: 4px; }
    .quota-source.user { background: #e8f5e9; color: #16b777; }
    .quota-source.group { background: #e3f2fd; color: #2196f3; }
    .quota-source.default { background: #f5f5f5; color: #999; }
    .att-preview { width: 36px; height: 36px; object-fit: cover; border-radius: 4px; border: 1px solid #eee; }
    .att-file-icon { width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; border-radius: 4px; background: #f5f5f5; color: #999; font-size: 20px; }
    .att-name { display: flex; align-items: center; gap: 8px; }
    .att-name span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 240px; }
    .category-tag { display: inline-block; padding: 1px 6px; border-radius: 3px; font-size: 12px; }
    .category-tag.image { background: #e8f5e9; color: #4caf50; }
    .category-tag.file { background: #e3f2fd; color: #2196f3; }
    .category-tag.video { background: #fff3e0; color: #ff9800; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding: 12px;">
    <div style="display:flex; flex-direction:column; gap:12px;">
        <div class="usage-bar" id="usageBar">
            <span class="usage-item"><i class="fa fa-user-o"></i> {{ $user->nickname ?: $user->username }}（{{ $user->username }}）</span>
            <span class="usage-item">用户组：<span class="usage-value" id="usageGroup">{{ $user->group->name ?? '未分组' }}</span></span>
            <span class="usage-item"><i class="fa fa-hdd-o"></i> 已用空间：<span class="usage-value" id="usageUsed">{{ $usage['used_mb'] }}MB</span></span>
            <span class="usage-item">空间配额：<span class="usage-value" id="usageQuota">{{ $usage['unlimited'] ? '不限' : $usage['quota_mb'].'MB' }}</span><span id="usageQuotaSource"></span></span>
            <span class="usage-item" id="usageRemainItem">剩余：<span class="usage-value" id="usageRemain">-</span></span>
            <div class="usage-progress" id="usageProgressWrap"><div class="bar" id="usageProgressBar" style="width:0%;"></div></div>
            <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="editQuotaBtn" data-permission="cmspro.myattach.user_manage">
                <i class="layui-icon layui-icon-edit"></i> 设置配额
            </button>
        </div>

        <div class="layui-card">
            <div class="layui-card-body">
                <form class="layui-form" action="" id="searchForm">
                    <div class="layui-inline">
                        <div class="layui-input-inline">
                            <input type="text" name="keyword" placeholder="文件名" class="layui-input" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <div class="layui-input-inline" style="width:120px;">
                            <select name="category">
                                <option value="">全部类型</option>
                                <option value="image">图片</option>
                                <option value="file">文件</option>
                                <option value="video">视频</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <div class="layui-input-inline" style="width:220px;">
                            <input type="text" name="date_range" id="dateRange" placeholder="上传日期范围" class="layui-input" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="userattdetail-query">
                            <i class="layui-icon layui-icon-search"></i> 查询
                        </button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary" id="resetBtn">
                            <i class="layui-icon layui-icon-refresh"></i> 重置
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="layui-card" style="flex:1;">
            <div class="layui-card-body">
                <script type="text/html" id="userattdetail-toolbar">
                    <button class="layui-btn layui-btn-danger layui-btn-sm" lay-event="batchRemove" data-permission="cmspro.myattach.user_manage">
                        <i class="layui-icon layui-icon-delete"></i> 批量删除
                    </button>
                </script>
                <table id="userattdetail-table" lay-filter="userattdetail-table"></table>
            </div>
        </div>
    </div>
</div>

<script type="text/html" id="userattdetail-name-tpl">
@verbatim
    <div class="att-name">
        {{# if(d.category === 'image' && d.url) { }}
        <img src="{{ d.url }}" class="att-preview" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
        <div class="att-file-icon" style="display:none;"><i class="layui-icon layui-icon-picture"></i></div>
        {{# } else if(d.category === 'video') { }}
        <div class="att-file-icon"><i class="layui-icon layui-icon-video"></i></div>
        {{# } else { }}
        <div class="att-file-icon"><i class="layui-icon layui-icon-file"></i></div>
        {{# } }}
        <span title="{{ d.name }}">{{ d.name }}</span>
    </div>
@endverbatim
</script>

<script type="text/html" id="userattdetail-category-tpl">
@verbatim
    <span class="category-tag {{ d.category }}">{{# if(d.category === 'image'){ }}图片{{# } else if(d.category === 'video'){ }}视频{{# } else { }}文件{{# } }}</span>
@endverbatim
</script>

<script type="text/html" id="userattdetail-size-tpl">
@verbatim
    {{# if(d.size < 1024){ }}{{ d.size }}B{{# } else if(d.size < 1024*1024){ }}{{ (d.size/1024).toFixed(1) }}KB{{# } else if(d.size < 1024*1024*1024){ }}{{ (d.size/1024/1024).toFixed(1) }}MB{{# } else { }}{{ (d.size/1024/1024/1024).toFixed(2) }}GB{{# } }}
@endverbatim
</script>

<script type="text/html" id="userattdetail-bar">
    <div class="layui-btn-container">
        <a class="layui-btn layui-btn-xs" lay-event="preview">预览</a>
        <a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="download">下载</a>
        <a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="copyUrl">复制</a>
        <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del" data-permission="cmspro.myattach.user_manage">删除</a>
    </div>
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'laydate', 'layer'], function() {
    var table = layui.table;
    var form = layui.form;
    var $ = layui.jquery;
    var laydate = layui.laydate;
    var layer = layui.layer;

    var userId = {{ (int) $userId }};
    var apiBase = '/api/admin/cmspro/myattach/users/' + userId;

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

    laydate.render({ elem: '#dateRange', range: '~' });

    function formatBytes(bytes) {
        bytes = bytes || 0;
        if (bytes < 1024) return bytes + 'B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + 'KB';
        if (bytes < 1073741824) return (bytes / 1048576).toFixed(1) + 'MB';
        return (bytes / 1073741824).toFixed(2) + 'GB';
    }

    function formatNum(value, digits) {
        return Number(value).toFixed(digits === undefined ? 1 : digits).replace(/\.0+$/, '').replace(/(\.\d*?)0+$/, '$1');
    }

    var quotaSourceLabels = { user: '专属', group: '用户组', 'default': '默认' };

    function renderQuotaSource(source) {
        if (!source) { $('#usageQuotaSource').empty(); return; }
        $('#usageQuotaSource').html('<span class="quota-source ' + source + '">' + (quotaSourceLabels[source] || source) + '</span>');
    }

    function renderUsage(usage) {
        $('#usageUsed').text(formatNum(usage.used_mb) + 'MB');
        if (usage.unlimited) {
            $('#usageQuota').text('不限');
            $('#usageRemainItem').hide();
            $('#usageProgressWrap').hide();
        } else {
            $('#usageQuota').text(usage.quota_mb + 'MB');
            $('#usageRemainItem').show();
            $('#usageRemain').text(formatBytes(usage.remaining_bytes || 0));
            $('#usageProgressWrap').show();
            var percent = usage.used_percent || 0;
            var $bar = $('#usageProgressBar');
            $bar.css('width', percent + '%');
            $bar.removeClass('warn full');
            if (percent >= 90) $bar.addClass('full');
            else if (percent >= 70) $bar.addClass('warn');
        }
        renderQuotaSource(usage.quota_source);
    }

    function loadUsage() {
        $.get(apiBase + '/usage', function(res) {
            if (res.code !== 0 || !res.data) return;
            renderUsage(res.data);
        });
    }

    // 首屏数据由服务端直出，避免二次请求闪烁
    renderUsage(@json($usage));

    var cols = [[
        { type: 'checkbox' },
        { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
        { title: '文件', field: 'name', align: 'center', minWidth: 240, templet: '#userattdetail-name-tpl' },
        { title: '大小', field: 'size', align: 'center', width: 100, templet: '#userattdetail-size-tpl' },
        { title: '类型', field: 'category', align: 'center', width: 80, templet: '#userattdetail-category-tpl' },
        { title: '上传时间', field: 'create_time', align: 'center', width: 170 },
        { title: '操作', toolbar: '#userattdetail-bar', align: 'center', width: 210, fixed: 'right' }
    ]];

    table.render({
        elem: '#userattdetail-table',
        url: apiBase + '/attachments',
        request: { pageName: 'page', limitName: 'per_page' },
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: cols,
        skin: false,
        toolbar: '#userattdetail-toolbar',
        defaultToolbar: [{ title: '刷新', layEvent: 'refresh', icon: 'layui-icon-refresh' }, 'filter', 'exports'],
        parseData: function(res) {
            return {
                "code": res.code === 0 ? 0 : 1,
                "msg": res.message || "",
                "count": res.data && res.data.pagination ? res.data.pagination.total : 0,
                "data": res.data ? res.data.items : []
            };
        },
        done: function() {
            // 权限脚本注入后隐藏无权限的操作按钮（iframe 子页面不继承父页 window）
            $('#userattdetail-table').next().find('[data-permission]').each(function() {
                if (!window.hasPermission || !window.hasPermission($(this).data('permission'))) {
                    $(this).hide();
                }
            });
        }
    });

    // 页面级按钮权限处理
    $('#editQuotaBtn[data-permission]').each(function() {
        if (!window.hasPermission || !window.hasPermission($(this).data('permission'))) {
            $(this).hide();
        }
    });

    form.on('submit(userattdetail-query)', function(data) {
        var where = { keyword: data.field.keyword, category: data.field.category };
        var range = data.field.date_range;
        if (range) {
            var parts = range.split('~');
            where.start_date = $.trim(parts[0]);
            where.end_date = $.trim(parts[1] || parts[0]);
        }
        table.reload('userattdetail-table', { where: where, page: { curr: 1 } });
        return false;
    });

    $('#resetBtn').on('click', function() {
        setTimeout(function() { table.reload('userattdetail-table', { where: {}, page: { curr: 1 } }); }, 50);
    });

    table.on('toolbar(userattdetail-table)', function(obj) {
        if (obj.event === 'refresh') { table.reload('userattdetail-table'); return; }
        if (!window.hasPermission || !window.hasPermission('cmspro.myattach.user_manage')) {
            layer.msg('无访问权限', { icon: 2 });
            return;
        }
        var checkData = table.checkStatus('userattdetail-table').data;
        if (checkData.length === 0) { layer.msg('未选中数据', { icon: 3 }); return; }
        var ids = checkData.map(function(item) { return item.id; });
        if (obj.event === 'batchRemove') { batchRemove(ids); }
    });

    table.on('tool(userattdetail-table)', function(obj) {
        var d = obj.data;
        if (obj.event === 'preview') { previewFile(d); }
        else if (obj.event === 'download') { downloadFile(d); }
        else if (obj.event === 'copyUrl') { copyUrl(d); }
        else if (obj.event === 'del') {
            if (!window.hasPermission || !window.hasPermission('cmspro.myattach.user_manage')) {
                layer.msg('无访问权限', { icon: 2 });
                return;
            }
            removeFile(obj);
        }
    });

    function previewFile(d) {
        if (d.category === 'image') {
            layer.open({
                type: 1, title: d.name, area: ['auto', 'auto'],
                maxWidth: 900, maxHeight: 600,
                content: '<div style="padding:10px;text-align:center;"><img src="' + d.url + '" style="max-width:860px;max-height:560px;"></div>'
            });
        } else if (d.category === 'video') {
            layer.open({
                type: 1, title: d.name, area: ['680px', '440px'],
                content: '<div style="padding:10px;text-align:center;"><video src="' + d.url + '" controls style="max-width:640px;max-height:400px;"></video></div>'
            });
        } else {
            window.open(d.url, '_blank');
        }
    }

    function downloadFile(d) {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', d.url, true);
        xhr.responseType = 'blob';
        // 原生 XMLHttpRequest 不走 jQuery 全局 401 处理，需自行判断
        xhr.onload = function() {
            if (xhr.status === 401) {
                layer.msg('登录已过期，请重新登录', {icon: 2, time: 1500}, function() {
                    window.location.href = '/admin/login?redirect=' + encodeURIComponent(window.location.pathname + window.location.search);
                });
                return;
            }
            if (xhr.status === 200) {
                var link = document.createElement('a');
                link.href = window.URL.createObjectURL(xhr.response);
                link.download = d.name;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                window.URL.revokeObjectURL(link.href);
                layer.msg('下载成功', { icon: 1, time: 1000 });
            } else {
                layer.msg('下载失败', { icon: 2 });
            }
        };
        xhr.onerror = function() { layer.msg('下载失败', { icon: 2 }); };
        xhr.send();
    }

    function copyUrl(d) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(d.url).then(function() {
                layer.msg('已复制链接', { icon: 1, time: 1000 });
            });
        } else {
            var input = document.createElement('input');
            input.value = d.url;
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            document.body.removeChild(input);
            layer.msg('已复制链接', { icon: 1, time: 1000 });
        }
    }

    function removeFile(obj) {
        layer.confirm('确定删除该附件？删除后无法恢复，该用户的占用空间将同步释放。', { icon: 3, title: '操作提示' }, function(index) {
            layer.close(index);
            doDestroy([obj.data.id]);
        });
    }

    function batchRemove(ids) {
        layer.confirm('确定删除选中的 ' + ids.length + ' 个附件？删除后无法恢复，该用户的占用空间将同步释放。', { icon: 3, title: '操作提示' }, function(index) {
            layer.close(index);
            doDestroy(ids);
        });
    }

    var destroying = false;

    function doDestroy(ids) {
        // 防重复提交：删除进行中时拦截再次点击（验收条目 I9）
        if (destroying) return;
        destroying = true;
        var loadIdx = layer.load(2);
        $.ajax({
            url: apiBase + '/attachments/destroy',
            type: 'DELETE',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify({ ids: ids }),
            success: function(res) {
                destroying = false;
                layer.close(loadIdx);
                if (res.code === 0) {
                    // 文案由服务端返回：文件与其他用户共用时物理文件会保留，
                    // 固定写「删除成功」会让管理员误以为磁盘空间已回收
                    layer.msg(res.message || '删除成功', { icon: 1, time: 1500 }, function() {
                        table.reload('userattdetail-table');
                        loadUsage();
                    });
                } else {
                    layer.msg(res.message || '删除失败', { icon: 2 });
                }
            },
            error: function(jqXHR) {
                destroying = false;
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

    // 设置该用户的专属配额
    $('#editQuotaBtn').on('click', function() {
        var currentOverride = @json($quotaOverride);
        var html = ''
            + '<div style="padding:16px 18px 4px;">'
            + '<div style="padding-bottom:12px;color:#999;font-size:12px;line-height:1.9;">'
            + '填 <strong>0</strong> 表示不限空间；<strong>留空</strong>表示移除专属配额、回落到用户组配额。'
            + '</div>'
            + '<input type="number" min="0" step="1" class="layui-input" id="userQuotaInput" '
            + 'value="' + (currentOverride === null ? '' : currentOverride) + '" placeholder="留空表示跟随用户组配额">'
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
                    url: apiBase + '/quota',
                    type: 'PUT',
                    dataType: 'json',
                    contentType: 'application/json',
                    data: JSON.stringify(payload),
                    success: function(res) {
                        layer.close(loadIdx);
                        if (res.code === 0) {
                            layer.close(index);
                            layer.msg(res.message || '保存成功', { icon: 1, time: 1200 });
                            loadUsage();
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
    });
});
</script>
</body>
</html>