<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>我的附件</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
    .usage-bar { background: #fff; border-radius: 6px; padding: 12px 16px; margin-bottom: 12px; display: flex; flex-wrap: wrap; gap: 18px; align-items: center; font-size: 13px; }
    .usage-bar .usage-item { display: flex; align-items: center; gap: 6px; color: #666; }
    .usage-bar .usage-item .usage-value { color: #16b777; font-weight: 600; }
    .usage-bar .usage-progress { flex: 1; min-width: 180px; max-width: 420px; height: 8px; background: #f0f0f0; border-radius: 4px; overflow: hidden; }
    .usage-bar .usage-progress .bar { height: 100%; background: #16b777; border-radius: 4px; transition: width .3s; }
    .usage-bar .usage-progress .bar.full { background: #ff5722; }
    .att-preview { width: 36px; height: 36px; object-fit: cover; border-radius: 4px; border: 1px solid #eee; }
    .att-file-icon { width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; border-radius: 4px; background: #f5f5f5; color: #999; font-size: 20px; }
    .att-name { display: flex; align-items: center; gap: 8px; }
    .att-name span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 220px; }
    .category-tag { display: inline-block; padding: 1px 6px; border-radius: 3px; font-size: 12px; }
    .category-tag.image { background: #e8f5e9; color: #4caf50; }
    .category-tag.file { background: #e3f2fd; color: #2196f3; }
    .category-tag.video { background: #fff3e0; color: #ff9800; }
    </style>
</head>
<body>
<div class="pear-container" style="padding: 12px;">
    <div style="display:flex; flex-direction:column; gap:12px;">
        <div class="usage-bar" id="usageBar">
            <span class="usage-item"><i class="fa fa-hdd-o"></i> 已用空间：<span class="usage-value" id="usageUsed">-</span></span>
            <span class="usage-item">空间配额：<span class="usage-value" id="usageQuota">-</span></span>
            <span class="usage-item" id="usageRemainItem">剩余：<span class="usage-value" id="usageRemain">-</span></span>
            <div class="usage-progress" id="usageProgressWrap"><div class="bar" id="usageProgressBar" style="width:0%;"></div></div>
        </div>

        <div class="layui-card">
            <div class="layui-card-body">
                <form class="layui-form" action="" id="searchForm">
                    <div class="layui-inline">
                        <div class="layui-input-inline">
                            <input type="text" name="keyword" placeholder="文件名" class="layui-input">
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
                        <div class="layui-input-inline" style="width:120px;">
                            <input type="text" name="start_date" id="startDate" placeholder="开始日期" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <div class="layui-input-inline" style="width:120px;">
                            <input type="text" name="end_date" id="endDate" placeholder="结束日期" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-md" lay-submit lay-filter="myatt-query">
                            <i class="layui-icon layui-icon-search"></i> 查询
                        </button>
                        <button type="reset" class="layui-btn layui-btn-md layui-btn-primary" id="resetBtn">
                            <i class="layui-icon layui-icon-refresh"></i> 重置
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="layui-card" style="flex:1;">
            <div class="layui-card-body">
                <script type="text/html" id="myatt-toolbar">
                    <button class="layui-btn layui-btn-danger layui-btn-sm" lay-event="batchRemove">
                        <i class="layui-icon layui-icon-delete"></i> 批量删除
                    </button>
                </script>
                <table id="myatt-table" lay-filter="myatt-table"></table>
            </div>
        </div>
    </div>

    <script type="text/html" id="myatt-name-tpl">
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

    <script type="text/html" id="myatt-category-tpl">
    @verbatim
        <span class="category-tag {{ d.category }}">{{# if(d.category === 'image'){ }}图片{{# } else if(d.category === 'video'){ }}视频{{# } else { }}文件{{# } }}</span>
    @endverbatim
    </script>

    <script type="text/html" id="myatt-size-tpl">
    @verbatim
        {{# if(d.size < 1024){ }}{{ d.size }}B{{# } else if(d.size < 1024*1024){ }}{{ (d.size/1024).toFixed(1) }}KB{{# } else { }}{{ (d.size/1024/1024).toFixed(1) }}MB{{# } }}
    @endverbatim
    </script>

    <script type="text/html" id="myatt-bar">
        <div class="layui-btn-container">
            <a class="layui-btn layui-btn-xs" lay-event="preview">预览</a>
            <a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="download">下载</a>
            <a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="copyUrl">复制</a>
            <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
        </div>
    </script>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'laydate', 'layer'], function() {
    var table = layui.table;
    var form = layui.form;
    var $ = layui.jquery;
    var laydate = layui.laydate;

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function() {
                layer.msg('登录已过期，请重新登录', {icon: 2, time: 1500}, function() {
                    window.location.href = '/user/login?redirect=' + encodeURIComponent(window.location.pathname + window.location.search);
                });
            }
        }
    });

    laydate.render({ elem: '#startDate' });
    laydate.render({ elem: '#endDate' });

    loadUsage();

    function formatBytes(bytes) {
        if (bytes < 1024) return bytes + 'B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + 'KB';
        if (bytes < 1073741824) return (bytes / 1048576).toFixed(1) + 'MB';
        return (bytes / 1073741824).toFixed(2) + 'GB';
    }

    function loadUsage() {
        $.get('/api/user/cmspro/myattach/usage', function(res) {
            if (res.code !== 0 || !res.data) return;
            var usage = res.data;
            $('#usageUsed').text(formatBytes(usage.used_bytes || 0));
            if (usage.unlimited) {
                $('#usageQuota').text('不限');
                $('#usageRemainItem').hide();
                $('#usageProgressWrap').hide();
            } else {
                $('#usageQuota').text((usage.quota_mb || 0) + 'MB');
                $('#usageRemainItem').show();
                $('#usageRemain').text(formatBytes(usage.remaining_bytes || 0));
                $('#usageProgressWrap').show();
                var percent = usage.used_percent || 0;
                var $bar = $('#usageProgressBar');
                $bar.css('width', percent + '%');
                $bar.toggleClass('full', percent >= 90);
            }
        });
    }

    var cols = [[
        { type: 'checkbox' },
        { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
        { title: '文件', field: 'name', align: 'center', minWidth: 220, templet: '#myatt-name-tpl' },
        { title: '大小', field: 'size', align: 'center', width: 100, templet: '#myatt-size-tpl' },
        { title: '类型', field: 'category', align: 'center', width: 80, templet: '#myatt-category-tpl' },
        { title: '上传时间', field: 'create_time', align: 'center', width: 170 },
        { title: '操作', toolbar: '#myatt-bar', align: 'center', width: 210, fixed: 'right' }
    ]];

    table.render({
        elem: '#myatt-table',
        url: '/api/user/cmspro/myattach/attachments',
        request: { pageName: 'page', limitName: 'per_page' },
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: cols,
        skin: false,
        toolbar: '#myatt-toolbar',
        defaultToolbar: [{ title: '刷新', layEvent: 'refresh', icon: 'layui-icon-refresh' }, 'filter', 'exports'],
        parseData: function(res) {
            return {
                "code": res.code === 0 ? 0 : 1,
                "msg": res.message || "",
                "count": res.data && res.data.pagination ? res.data.pagination.total : 0,
                "data": res.data ? res.data.items : []
            };
        },
        done: function() {}
    });

    form.on('submit(myatt-query)', function(data) {
        table.reload('myatt-table', { where: data.field, page: { curr: 1 } });
        return false;
    });

    $('#resetBtn').on('click', function() {
        setTimeout(function() { table.reload('myatt-table', { where: {}, page: { curr: 1 } }); }, 50);
    });

    table.on('toolbar(myatt-table)', function(obj) {
        if (obj.event === 'refresh') { table.reload('myatt-table'); return; }
        var checkData = table.checkStatus('myatt-table').data;
        if (checkData.length === 0) { layer.msg('未选中数据', { icon: 3 }); return; }
        var ids = checkData.map(function(item) { return item.id; });
        if (obj.event === 'batchRemove') { batchRemove(ids); }
    });

    table.on('tool(myatt-table)', function(obj) {
        var d = obj.data;
        if (obj.event === 'preview') { previewFile(d); }
        else if (obj.event === 'download') { downloadFile(d); }
        else if (obj.event === 'copyUrl') { copyUrl(d); }
        else if (obj.event === 'del') { removeFile(obj); }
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

    // 点击文件列缩略图弹出预览（委托绑定，兼容表格重载）
    $(document).on('click', '.att-preview', function() {
        var $img = $(this);
        var name = $img.closest('.att-name').find('span').attr('title') || '图片预览';
        layer.open({
            type: 1, title: name, area: ['auto', 'auto'],
            maxWidth: 900, maxHeight: 600,
            content: '<div style="padding:10px;text-align:center;"><img src="' + $img.attr('src') + '" style="max-width:860px;max-height:560px;"></div>'
        });
    });

    function downloadFile(d) {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', d.url, true);
        xhr.responseType = 'blob';
        // 原生 XMLHttpRequest 不走 jQuery 全局 401 处理，需自行判断
        xhr.onload = function() {
            if (xhr.status === 401) {
                layer.msg('登录已过期，请重新登录', {icon: 2, time: 1500}, function() {
                    window.location.href = '/user/login?redirect=' + encodeURIComponent(window.location.pathname + window.location.search);
                });
                return;
            }
            if (xhr.status === 200) {
                var blob = xhr.response;
                var link = document.createElement('a');
                link.href = window.URL.createObjectURL(blob);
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
        var url = d.url;
        if (navigator.clipboard) {
            navigator.clipboard.writeText(url).then(function() {
                layer.msg('已复制链接', { icon: 1, time: 1000 });
            });
        } else {
            var input = document.createElement('input');
            input.value = url;
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            document.body.removeChild(input);
            layer.msg('已复制链接', { icon: 1, time: 1000 });
        }
    }

    function removeFile(obj) {
        layer.confirm('确定删除该附件？删除后无法恢复，占用的空间将同步释放。', { icon: 3, title: '操作提示' }, function(index) {
            layer.close(index);
            doDestroy([obj.data.id]);
        });
    }

    function batchRemove(ids) {
        layer.confirm('确定删除选中的 ' + ids.length + ' 个附件？删除后无法恢复，占用的空间将同步释放。', { icon: 3, title: '操作提示' }, function(index) {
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
            url: '/api/user/cmspro/myattach/attachments/destroy',
            type: 'DELETE',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify({ ids: ids }),
            success: function(res) {
                destroying = false;
                layer.close(loadIdx);
                if (res.code === 0) {
                    // 文案由服务端返回：文件与其他用户共用时物理文件会保留，
                    // 固定写「删除成功」会让用户误以为磁盘空间已回收
                    layer.msg(res.message || '删除成功', { icon: 1, time: 1500 }, function() {
                        table.reload('myatt-table');
                        loadUsage();
                    });
                } else {
                    layer.msg(res.message || '删除失败', { icon: 2 });
                }
            },
            error: function(jqXHR) {
                destroying = false;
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
    }
});
</script>
</body>
</html>
