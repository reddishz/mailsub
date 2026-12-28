# mailsub

Joomla 邮件订阅扩展。

站点访客留下邮箱后，可在新文章发布时收到通知。接收人点击邮件中的取消链接即可退订。

![邮件订阅示意图：留邮箱、收回执、收新文章通知](assets/subscribe-flow.png)

产品页：[以设计为边界，代码靠 AI：两个 Joomla 插件的实战案例](https://srs.pub/case/design-centric-ai-coding.html)

## 安装

1. 在 Joomla 5.4 后台打开 **系统 → 安装 → 扩展**，两种方式任选：
   - **从网址安装**：切换到 **Install from URL**，填入下面的地址并安装。

     ```text
     https://github.com/reddishz/mailsub/releases/latest/download/pkg_mailsub.zip
     ```

   - **上传安装包**：下载 [pkg_mailsub.zip](https://github.com/reddishz/mailsub/releases/latest/download/pkg_mailsub.zip)，再切换到 **Upload Package File** 上传安装。

   以上地址始终指向最新正式版。
2. 启用 **System - Mail Subscribe**。
3. 发布 **Mail Subscribe** 模块，并指定显示位置。
4. 确认站点能够发信。

安装后，站点会记住本产品的更新通道。之后可在 **系统 → 更新 → 扩展** 中检查并安装新版本。变更说明见 [CHANGELOG.md](CHANGELOG.md)。

## 使用

- 访客在前台模块提交有效邮箱后立即订阅，并收到订阅回执。回执不是生效条件。
- 本机成功提交后，入口显示已订阅；点击后可再次提交。
- 文章第一次变为已发布时，仍可接收的邮箱会收到该文通知。
- 通知邮件显示封面、标题、摘要和阅读按钮。封面取文章的全文图，没有时取简介图；摘要取文章简介，没有时取元描述。
- 通知邮件含取消链接，打开后立即停止后续通知。回执邮件也提供取消方式。
- 邮件使用站点前台的默认语言，目前提供中文和英文，其他语言使用英文。
- 插件参数可填写管理员邮箱。留空时，统计消息发到站点发信邮箱。两个都没有则不发送统计消息。订阅、退订和新文章发送完成后会发出统计消息。

问题反馈：[Issues](https://github.com/reddishz/mailsub/issues)

许可证：[GPL-2.0-or-later](LICENSE)
