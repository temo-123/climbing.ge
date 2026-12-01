<template>
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row">
                <div class="col-md-12">
                    <breadcrumb />
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-md-12 mb-2 d-flex justify-content-end">
                    <button type="button" class="btn btn-outline-primary btn-sm" @click="$refs.queue_test_modal.show_modal()">
                        <i class="fa fa-stethoscope"></i> {{ $t('admin.mail_queue_test.open_btn') }}
                    </button>
                </div>
                <div class="col-md-12 mb-3">
                    <mail_notification_widget />
                </div>
            </div>
        </div>

        <mail_queue_test_modal ref="queue_test_modal" />
    </div>
</template>

<script>
import breadcrumb from '../../items/BreadcrumbComponent.vue'
import mail_notification_widget from '../../items/dashboards/MailNotificationWidget.vue'
import mail_queue_test_modal from '../../items/modal/MailQueueTestModal.vue'

export default {
    components: { breadcrumb, mail_notification_widget, mail_queue_test_modal },
}
</script>
