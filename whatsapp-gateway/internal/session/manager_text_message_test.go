package session

import (
	"testing"
)

// v0.10.7 — buildTextMessage: polos (kompatibel mundur) vs quote/mention.

func TestBuildTextMessage_NoOpts_PlainConversation(t *testing.T) {
	for _, opts := range []*GroupSendOptions{nil, {}} {
		msg := buildTextMessage("", "halo", opts)
		if msg.GetConversation() != "halo" {
			t.Fatalf("expected plain Conversation 'halo', got %q", msg.GetConversation())
		}
		if msg.GetExtendedTextMessage() != nil {
			t.Fatalf("expected no ExtendedTextMessage for plain send")
		}
	}
}

func TestBuildTextMessage_QuoteOnly_DefaultParticipantIsOwnJID(t *testing.T) {
	own := "628111@s.whatsapp.net"
	msg := buildTextMessage(own, "balasan", &GroupSendOptions{
		QuotedMessageID: "ABC123",
		QuotedText:      "pesan tiket asli",
	})
	ext := msg.GetExtendedTextMessage()
	if ext == nil || ext.GetText() != "balasan" {
		t.Fatalf("expected ExtendedTextMessage text 'balasan'")
	}
	ci := ext.GetContextInfo()
	if ci.GetStanzaID() != "ABC123" {
		t.Fatalf("expected StanzaID ABC123, got %q", ci.GetStanzaID())
	}
	if ci.GetParticipant() != own {
		t.Fatalf("expected Participant default to ownJID %q, got %q", own, ci.GetParticipant())
	}
	if ci.GetQuotedMessage().GetConversation() != "pesan tiket asli" {
		t.Fatalf("expected quoted text preserved")
	}
	if len(ci.GetMentionedJID()) != 0 {
		t.Fatalf("expected no mentions")
	}
}

func TestBuildTextMessage_ExplicitParticipantPhone_NormalizedToJID(t *testing.T) {
	msg := buildTextMessage("628own@s.whatsapp.net", "x", &GroupSendOptions{
		QuotedMessageID:   "ID1",
		QuotedParticipant: "087800001234",
	})
	got := msg.GetExtendedTextMessage().GetContextInfo().GetParticipant()
	if got != "6287800001234@s.whatsapp.net" {
		t.Fatalf("expected normalized participant JID, got %q", got)
	}
}

func TestBuildTextMessage_MentionOnly(t *testing.T) {
	msg := buildTextMessage("", "halo @6287884374939", &GroupSendOptions{
		MentionedPhones: []string{"087884374939", "6281111"},
	})
	ci := msg.GetExtendedTextMessage().GetContextInfo()
	jids := ci.GetMentionedJID()
	if len(jids) != 2 {
		t.Fatalf("expected 2 mentioned JIDs, got %d", len(jids))
	}
	if jids[0] != "6287884374939@s.whatsapp.net" {
		t.Fatalf("expected normalized mention JID, got %q", jids[0])
	}
	if ci.GetStanzaID() != "" {
		t.Fatalf("expected no quote when mention-only")
	}
}

func TestBuildTextMessage_QuoteAndMention(t *testing.T) {
	msg := buildTextMessage("628own@s.whatsapp.net", "@628 ambil", &GroupSendOptions{
		QuotedMessageID: "Q1",
		MentionedPhones: []string{"628999"},
	})
	ci := msg.GetExtendedTextMessage().GetContextInfo()
	if ci.GetStanzaID() != "Q1" || len(ci.GetMentionedJID()) != 1 {
		t.Fatalf("expected both quote and mention present")
	}
}

func TestGroupSendOptions_IsEmpty(t *testing.T) {
	cases := map[bool]*GroupSendOptions{
		true:  {QuotedText: "ada teks tapi tanpa id/mention"},
		false: {QuotedMessageID: "X"},
	}
	for want, o := range cases {
		if o.isEmpty() != want {
			t.Fatalf("isEmpty mismatch for %+v: want %v", o, want)
		}
	}
	if (&GroupSendOptions{MentionedPhones: []string{"628"}}).isEmpty() {
		t.Fatalf("mention-only should not be empty")
	}
}
