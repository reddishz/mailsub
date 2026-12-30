# mailsub

Email subscription for Joomla.

A visitor leaves an email address. When the site publishes a new article, that reader receives a notice. The notice includes a cancel link.

![Before: the reader list belongs to the platform. After: a subscribe form and a new-article mail with cover, title and Read more.](assets/subscribe-compare-en.png)

Product page: [以设计为边界，代码靠 AI：两个 Joomla 插件的实战案例](https://srs.pub/case/design-centric-ai-coding.html)

## Install

1. In the Joomla 5.4 administrator, open **System → Install → Extensions**. Use either method:
   - **Install from URL**: switch to **Install from URL**, paste the address below, and install.

     ```text
     https://github.com/reddishz/mailsub/releases/latest/download/pkg_mailsub.zip
     ```

   - **Upload the package**: download [pkg_mailsub.zip](https://github.com/reddishz/mailsub/releases/latest/download/pkg_mailsub.zip), switch to **Upload Package File**, and upload it.

   Both addresses always point to the latest stable release.
2. Enable **System - Mail Subscribe**.
3. Publish the **Mail Subscribe** module and choose its position.
4. Confirm that the site can send mail.

After installation, the site remembers this product's update channel. Later versions can be checked and installed under **System → Update → Extensions**. See [CHANGELOG.md](CHANGELOG.md).

## Use

- A visitor who submits a valid address is subscribed at once and receives a receipt. The receipt is not required for the subscription to take effect.
- After a successful submit on this browser, the form shows Subscribed. Clicking it shows the form again.
- When an article first becomes published, addresses that can still receive mail get a notice for that article.
- The notice shows the cover, title, summary and a read button. The cover is the full-article image, or the intro image if there is no full-article image. The summary is the article intro, or the meta description if there is no intro.
- The notice contains a cancel link. Opening it stops further notices immediately. The receipt also offers a way to cancel.
- Mail uses the site's default front-end language. Chinese and English are included. Other languages use English.
- The plugin can name an administrator email. If it is empty, statistics go to the site mail-from address. If both are empty, statistics are not sent. A statistics message is sent after a subscribe, an unsubscribe, and a finished article send.

Issues: [Issues](https://github.com/reddishz/mailsub/issues)

License: [GPL-2.0-or-later](LICENSE)

---

# mailsub

Joomla 邮件订阅扩展。

站点访客留下邮箱后，可在新文章发布时收到通知。接收人点击邮件中的取消链接即可退订。

![之前：读者名单在平台手里。之后：订阅框，以及带封面、标题和阅读全文的新文章通知。](assets/subscribe-compare.png)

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
