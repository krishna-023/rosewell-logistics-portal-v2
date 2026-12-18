<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\DispatchLoad;
use App\Models\DriverProfile;
use App\Models\Message;
use App\Models\User;
use App\Notifications\NewDriverMessageNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DriverMessagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_driver_can_sign_in_to_the_driver_portal(): void
    {
        $driver = $this->makeDriver('Driver One', 'driver.one@test.local');

        $this->post(route('driver.login.submit'), [
            'email' => $driver->email,
            'password' => 'driver-password-123',
        ])->assertRedirect(route('driver.messages.index'));

        $this->get(route('driver.messages.index'))->assertOk()->assertSee('Your messages');
    }

    public function test_driver_can_only_open_conversations_assigned_to_their_account(): void
    {
        $driverOne = $this->makeDriver('Driver One', 'driver.one@test.local');
        $driverTwo = $this->makeDriver('Driver Two', 'driver.two@test.local');
        $conversation = Conversation::create([
            'driver_user_id' => $driverOne->id,
            'conversation_key' => $driverOne->id.':general',
            'started_by_user_id' => null,
        ]);

        $this->actingAs($driverOne)->get(route('driver.messages.show', $conversation))->assertOk();
        $this->actingAs($driverTwo)->get(route('driver.messages.show', $conversation))->assertNotFound();
    }

    public function test_dispatch_message_creates_a_database_notification_for_the_driver(): void
    {
        Notification::fake();
        $admin = User::create([
            'name' => 'Dispatch Admin',
            'email' => 'admin-messenger@test.local',
            'password' => 'admin-password-123',
            'role' => 'admin',
        ]);
        $driver = $this->makeDriver('Driver One', 'driver.one@test.local');
        $conversation = Conversation::create([
            'driver_user_id' => $driver->id,
            'conversation_key' => $driver->id.':general',
            'started_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('dispatch.messages.send', $conversation), [
            'body' => 'Please send pickup photos.',
        ])->assertRedirect(route('dispatch.messages.show', $conversation));

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_id' => $admin->id,
            'body' => 'Please send pickup photos.',
        ]);
        Notification::assertSentTo($driver, NewDriverMessageNotification::class);
    }


    public function test_driver_messages_are_shared_with_every_dispatch_staff_member_and_driver_usernames_are_listed(): void
    {
        Notification::fake();

        $admin = User::create([
            'name' => 'Shared Inbox Admin',
            'email' => 'shared-admin@test.local',
            'password' => 'admin-password-123',
            'role' => 'admin',
        ]);
        $dispatcher = User::create([
            'name' => 'Evening Dispatcher',
            'email' => 'evening.dispatcher@test.local',
            'password' => 'dispatcher-password-123',
            'role' => 'dispatcher',
        ]);
        $driver = $this->makeDriver('Driver Shared', 'driver.shared@test.local');
        $oldLoad = DispatchLoad::create([
            'work_day' => now()->subDays(30)->toDateString(),
            'company' => 'Historical Freight Co.',
            'load_number' => 'SHARED-OLD-30',
            'status' => 'Delivered',
        ]);
        $conversation = Conversation::create([
            'driver_user_id' => $driver->id,
            'dispatch_load_id' => $oldLoad->id,
            'conversation_key' => $driver->id.':'.$oldLoad->id,
            'started_by_user_id' => $admin->id,
        ]);

        $this->actingAs($driver)->post(route('driver.messages.send', $conversation), [
            'body' => 'POD uploaded for the historical load.',
        ])->assertRedirect(route('driver.messages.show', $conversation));

        Notification::assertSentTo($admin, NewDriverMessageNotification::class);
        Notification::assertSentTo($dispatcher, NewDriverMessageNotification::class);

        $this->actingAs($dispatcher)->get(route('dispatch.messages.index'))
            ->assertOk()
            ->assertSee('All drivers and login usernames')
            ->assertSee('driver.shared@test.local')
            ->assertSee('SHARED-OLD-30');

        $this->get(route('dispatch.messages.show', $conversation))
            ->assertOk()
            ->assertSee('POD uploaded for the historical load.')
            ->assertSee('driver.shared@test.local');
    }

    public function test_dispatch_message_also_notifies_other_dispatch_staff_members(): void
    {
        Notification::fake();
        $admin = User::create([
            'name' => 'Primary Admin',
            'email' => 'primary-admin@test.local',
            'password' => 'admin-password-123',
            'role' => 'admin',
        ]);
        $dispatcher = User::create([
            'name' => 'Second Dispatcher',
            'email' => 'second-dispatcher@test.local',
            'password' => 'dispatcher-password-123',
            'role' => 'dispatcher',
        ]);
        $driver = $this->makeDriver('Driver Two', 'driver.two.shared@test.local');
        $conversation = Conversation::create([
            'driver_user_id' => $driver->id,
            'conversation_key' => $driver->id.':general',
            'started_by_user_id' => $admin->id,
        ]);

        $this->actingAs($dispatcher)->post(route('dispatch.messages.send', $conversation), [
            'body' => 'Please confirm your delivery appointment.',
        ])->assertRedirect(route('dispatch.messages.show', $conversation));

        Notification::assertSentTo($admin, NewDriverMessageNotification::class);
        Notification::assertSentTo($driver, NewDriverMessageNotification::class);
        Notification::assertNotSentTo($dispatcher, NewDriverMessageNotification::class);
    }


    public function test_shared_staff_conversation_notifications_are_independent_per_staff_user(): void
    {
        Notification::fake();
        $admin = User::create(['name' => 'Read Admin', 'email' => 'read-admin@test.local', 'password' => 'admin-password-123', 'role' => 'admin']);
        $dispatcher = User::create(['name' => 'Read Dispatcher', 'email' => 'read-dispatcher@test.local', 'password' => 'dispatcher-password-123', 'role' => 'dispatcher']);
        $driver = $this->makeDriver('Read Driver', 'read-driver@test.local');
        $conversation = Conversation::create([
            'driver_user_id' => $driver->id,
            'conversation_key' => $driver->id.':general',
            'started_by_user_id' => $admin->id,
        ]);

        $this->actingAs($driver)->post(route('driver.messages.send', $conversation), [
            'body' => 'Please confirm pickup time.',
        ])->assertRedirect(route('driver.messages.show', $conversation));

        // A dispatcher opening the shared thread sees the message and records
        // their own read receipt without marking it read for another staff user.
        $message = Message::query()->where('conversation_id', $conversation->id)->firstOrFail();
        $this->actingAs($dispatcher)->get(route('dispatch.messages.show', $conversation))->assertOk();
        $this->assertDatabaseHas('message_reads', ['message_id' => $message->id, 'user_id' => $dispatcher->id]);
        $this->assertDatabaseMissing('message_reads', ['message_id' => $message->id, 'user_id' => $admin->id]);
    }


    public function test_message_can_reply_to_another_message_in_the_same_conversation(): void
    {
        Notification::fake();
        $admin = User::create(['name' => 'Reply Admin', 'email' => 'reply-admin@test.local', 'password' => 'admin-password-123', 'role' => 'admin']);
        $driver = $this->makeDriver('Reply Driver', 'reply-driver@test.local');
        $conversation = Conversation::create([
            'driver_user_id' => $driver->id,
            'conversation_key' => $driver->id.':general',
            'started_by_user_id' => $admin->id,
        ]);
        $original = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $driver->id,
            'sender_name' => $driver->name,
            'body' => 'I am at the pickup location.',
        ]);

        $this->actingAs($admin)->post(route('dispatch.messages.send', $conversation), [
            'body' => 'Thanks for the update.',
            'reply_to_message_id' => $original->id,
        ])->assertRedirect(route('dispatch.messages.show', $conversation));

        $reply = Message::query()->where('body', 'Thanks for the update.')->firstOrFail();
        $this->assertSame($original->id, $reply->reply_to_message_id);
        $this->assertSame('I am at the pickup location.', $reply->replyTo->body);
    }

    public function test_user_can_delete_their_own_message_and_its_private_attachment(): void
    {
        \Illuminate\Support\Facades\Storage::fake('driver_messages');
        Notification::fake();
        $driver = $this->makeDriver('Delete Driver', 'delete-driver@test.local');
        $conversation = Conversation::create([
            'driver_user_id' => $driver->id,
            'conversation_key' => $driver->id.':general',
            'started_by_user_id' => null,
        ]);
        $path = 'messages/'.$conversation->id.'/proof.jpg';
        \Illuminate\Support\Facades\Storage::disk('driver_messages')->put($path, 'fake-image-bytes');
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $driver->id,
            'sender_name' => $driver->name,
            'body' => 'Please see the attached proof.',
            'attachment_disk' => 'driver_messages',
            'attachment_path' => $path,
            'attachment_name' => 'proof.jpg',
            'attachment_mime' => 'image/jpeg',
            'attachment_size' => 16,
        ]);

        $this->actingAs($driver)->delete(route('driver.messages.destroy', [$conversation, $message]))
            ->assertRedirect(route('driver.messages.show', $conversation));

        $this->assertDatabaseMissing('messages', ['id' => $message->id]);
        \Illuminate\Support\Facades\Storage::disk('driver_messages')->assertMissing($path);
    }

    public function test_driver_cannot_delete_another_persons_message(): void
    {
        $admin = User::create(['name' => 'Delete Admin', 'email' => 'delete-admin@test.local', 'password' => 'admin-password-123', 'role' => 'admin']);
        $driver = $this->makeDriver('Protected Driver', 'protected-driver@test.local');
        $conversation = Conversation::create([
            'driver_user_id' => $driver->id,
            'conversation_key' => $driver->id.':general',
            'started_by_user_id' => $admin->id,
        ]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $admin->id,
            'sender_name' => $admin->name,
            'body' => 'Dispatcher instructions.',
        ]);

        $this->actingAs($driver)->delete(route('driver.messages.destroy', [$conversation, $message]))
            ->assertForbidden();

        $this->assertDatabaseHas('messages', ['id' => $message->id]);
    }

    public function test_attachment_save_action_downloads_the_private_file(): void
    {
        \Illuminate\Support\Facades\Storage::fake('driver_messages');
        $driver = $this->makeDriver('Download Driver', 'download-driver@test.local');
        $conversation = Conversation::create([
            'driver_user_id' => $driver->id,
            'conversation_key' => $driver->id.':general',
            'started_by_user_id' => null,
        ]);
        $path = 'messages/'.$conversation->id.'/proof.pdf';
        \Illuminate\Support\Facades\Storage::disk('driver_messages')->put($path, '%PDF-1.4 test');
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $driver->id,
            'sender_name' => $driver->name,
            'attachment_disk' => 'driver_messages',
            'attachment_path' => $path,
            'attachment_name' => 'delivery-proof.pdf',
            'attachment_mime' => 'application/pdf',
            'attachment_size' => 13,
        ]);

        $this->actingAs($driver)->get(route('driver.messages.attachment.download', [$conversation, $message]))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=delivery-proof.pdf');
    }

    private function makeDriver(string $name, string $email): User
    {
        $driver = User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'driver-password-123',
            'role' => 'driver',
        ]);

        $driver->driverProfile()->create([
            'driver_name' => $name,
            'active' => true,
            'sms_opt_in' => false,
            'whatsapp_opt_in' => false,
        ]);

        return $driver;
    }
}
