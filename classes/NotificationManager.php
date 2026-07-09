<?php namespace Albrightlabs\DevNotify\Classes;

use Mail;
use Config;
use Backend\Models\User;
use Twilio\Rest\Client as TwilioClient;
use Albrightlabs\DevNotify\Models\Settings;

/**
 * Message Class
 */
class NotificationManager
{
    /**
     * Sends an SMS or email notification
     *
     * arributes: content
     *
     * usage: add use Albrightlabs\DevNotify\Classes\NotificationManager, then to send message,
     * call the NotificationManager::send(MESSAGE_CONTENT).
     */
    public static function send($content, $log = null)
    {

        // check if notification threshold is enabled
        if (Settings::get('set_notification_threshold')) {

            // log levels
            $levels = array();
            $levels['emergency'] = 8;
            $levels['alert'] = 7;
            $levels['critical'] = 6;
            $levels['error'] = 5;
            $levels['warning'] = 4;
            $levels['notice'] = 3;
            $levels['info'] = 2;
            $levels['debug'] = 1;

            // get the threshold
            $threshold = Settings::get('notification_threshold');

            // stop process if does not meet threshold
            if($levels[$log->level] >= $threshold){
                // eveything good, do nothing
            }
            else{
                // doesn't pass, return
                return;
            }
        }

        // get admins froms settings
        $admins = Settings::get('administrators');

        // sent email if enabled
        if (Settings::get('email_notifications_enabled')) {
            $subject = 'New error logged!';
            if (Settings::get('prefix_application_name_to_notification')) {
                if ($app_name = Config::get('app.name')) {
                    $subject = $app_name.': '.$subject;
                }
            }
            foreach ($admins as $admin_id) {
                if ($admin = User::find($admin_id)) {
                    $admin_name = '';
                    if (null != $admin->first_name) {
                        $admin_name .= $admin->first_name;
                    }
                    if (null != $admin->first_name && null != $admin->last_name) {
                        $admin_name .= ' ';
                    }
                    if (null != $admin->first_name) {
                        $admin_name .= $admin->last_name;
                    }
                    $from = array();
                    $from['name']  = Config::get('mail.from.name');
                    $from['email'] = Config::get('mail.from.address');
                    $vars = [
                        'content' => $content,
                    ];
                    if (Settings::get('append_log_to_email') && null != $log->message) {
                        $vars['log'] = $log->message ?? null;
                    }
                    Mail::send('albrightlabs.devnotify::mail.notification', $vars, function($message) use ($from, $admin, $admin_name, $subject) {
                        $message->from($from['email'], $from['name']);
                        $message->to($admin->email, $admin_name);
                        $message->subject($subject);
                    });

                }
            }
        }

        // send sms if enabled
        if (Settings::get('enable_sms_notifications')) {
            $sid   = Settings::get('twilio_sid');
            $token = Settings::get('twilio_token');
            $from  = self::normalizePhoneNumber(Settings::get('twilio_number'));

            if ($sid && $token && $from) {
                $twilio = new TwilioClient($sid, $token);
                if (Settings::get('prefix_application_name_to_notification')) {
                    if ($app_name = Config::get('app.name')) {
                        $content = $app_name.': '.$content;
                    }
                }
                foreach ($admins as $admin_id) {
                    if ($admin = User::find($admin_id)) {
                        $to = self::normalizePhoneNumber($admin->albrightlabs_devnotify_phone);
                        if (null != $to) {
                            $twilio->messages->create(
                                $to,
                                [
                                    'from' => $from,
                                    'body' => $content,
                                ]
                            );
                        }
                    }
                }
            }
        }

    }

    /**
     * Normalizes a North American phone number to the E.164 form Twilio expects,
     * e.g. "(555) 867-5309" becomes "+15558675309".
     *
     * Returns null when the value does not yield a usable 10-digit number, so
     * callers can skip it rather than hand Twilio something it will reject.
     */
    protected static function normalizePhoneNumber($value)
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        // Tolerate a leading country code, with or without the "+".
        if (strlen($digits) === 11 && substr($digits, 0, 1) === '1') {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) !== 10) {
            return null;
        }

        return '+1'.$digits;
    }
}
